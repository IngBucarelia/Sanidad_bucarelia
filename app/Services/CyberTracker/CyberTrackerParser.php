<?php

namespace App\Services\CyberTracker;

use App\Models\FormScreen;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use RuntimeException;

class CyberTrackerParser
{
    public const MAX_XML_BYTES = 16_777_216; // 16 MB

    private const ZERO_GUID = '{00000000-0000-0000-0000-000000000000}';

    private const CONTROL_NAV = 'DD2F292A';

    private const CONTROL_LIST = '289461C2';

    private const CONTROL_DATE = '5DFF7D37';

    private const CONTROL_NUMBER = '5D9A98BA';

    private const CONTROL_TEXT = '49728018';

    private const CONTROL_SAVE = 'EE341CF4';

    private const CONTROL_COVER_TEXT = 'F4D19E36';

    private const CONTROL_IMAGE = 'A25E984A';

    /**
     * Parse CyberTracker Classic Screens.xml and Elements.xml into a normalized structure.
     *
     * @return array{
     *     project_name: string,
     *     elements_count: int,
     *     start_screen_guid: ?string,
     *     screens: list<array<string, mixed>>,
     *     warnings: list<array{level: string, screen: string, message: string, code: string}>,
     *     unsupported_controls: list<array{screen: string, guid: string, name: string}>,
     *     stats: array{screens: int, options: int, branches: int, save_buttons: int, return_points: int, warnings: int, unsupported: int, replaced_system_screens: int}
     * }
     */
    public function parse(string $screensXml, string $elementsXml, string $sourceName = ''): array
    {
        $elementsDoc = $this->loadSafeXml($elementsXml, 'Elements.xml');
        $screensDoc = $this->loadSafeXml($screensXml, 'Screens.xml');

        $elements = $this->parseElements($elementsDoc);
        $warnings = [];
        $unsupportedControls = [];
        $rawScreens = $this->parseScreens($screensDoc, $elements, $warnings, $unsupportedControls);

        if ($rawScreens === []) {
            throw new RuntimeException('No se encontraron pantallas (TctScreen) en Screens.xml.');
        }

        // Index screens by normalized GUID
        $screensByGuid = [];
        foreach ($rawScreens as $screen) {
            $screensByGuid[$screen['guid']] = $screen;
        }

        foreach ($rawScreens as &$screen) {
            $screen['is_return_point'] = false;

            if ($screen['next_screen_guid'] !== null) {
                if (! isset($screensByGuid[$screen['next_screen_guid']])) {
                    $warnings[] = [
                        'level' => 'warning',
                        'screen' => $screen['title'],
                        'code' => 'missing_next_screen',
                        'message' => "La navegación apunta a una pantalla inexistente ({$screen['next_screen_guid']}).",
                    ];
                    $screen['next_screen_guid'] = null;
                } else {
                    $screen['next_screen_title'] = $screensByGuid[$screen['next_screen_guid']]['title'];
                }
            }

            $validLinks = [];
            foreach ($screen['options'] as &$option) {
                $target = $option['target_screen_guid'];
                if ($target === null) {
                    continue;
                }
                if (! isset($screensByGuid[$target])) {
                    $warnings[] = [
                        'level' => 'warning',
                        'screen' => $screen['title'],
                        'code' => 'missing_branch_screen',
                        'message' => "La opción «{$option['label']}» apunta a una pantalla inexistente ({$target}).",
                    ];
                    $option['target_screen_guid'] = null;
                    $option['target_screen_title'] = null;
                    continue;
                }
                $option['target_screen_title'] = $screensByGuid[$target]['title'];
                $validLinks[] = [
                    'option_guid' => $option['guid'],
                    'option_label' => $option['label'],
                    'target_guid' => $target,
                    'target_title' => $screensByGuid[$target]['title'],
                ];
            }
            unset($option);

            foreach ($screen['save_buttons'] as &$button) {
                $target = $button['target_screen_guid'];
                if ($target === null) {
                    continue;
                }
                if (! isset($screensByGuid[$target])) {
                    $warnings[] = [
                        'level' => 'warning',
                        'screen' => $screen['title'],
                        'code' => 'missing_save_screen',
                        'message' => "El botón «{$button['label']}» apunta a una pantalla inexistente ({$target}).",
                    ];
                    $button['target_screen_guid'] = null;
                    $button['target_screen_title'] = null;

                    continue;
                }

                $button['target_screen_title'] = $screensByGuid[$target]['title'];
            }
            unset($button);

            $screen['save_screen_guid'] = $screen['save_buttons'][0]['target_screen_guid'] ?? null;
            $screen['links_resolved'] = $validLinks;
        }
        unset($screen);

        $startGuid = $rawScreens[0]['guid'];
        $replacedSystemScreens = 0;

        foreach ($rawScreens as $index => &$screen) {
            $screen['system_equivalent'] = null;
            if ($index === 0) {
                $screen['system_equivalent'] = 'start';
                $replacedSystemScreens++;
            } elseif ($this->normalizeComparableTitle($screen['title']) === 'trabajador') {
                $screen['system_equivalent'] = 'worker_document';
                $replacedSystemScreens++;
            }
        }
        unset($screen);

        // Compute stats
        $optionsCount = 0;
        $branchesCount = 0;
        $returnPointsCount = 0;
        $saveButtonsCount = 0;
        foreach ($rawScreens as $screen) {
            $optionsCount += count($screen['options']);
            $branchesCount += count($screen['links_resolved']) + ($screen['next_screen_guid'] !== null ? 1 : 0);
            $saveButtonsCount += count($screen['save_buttons']);
            if ($screen['is_return_point']) {
                $returnPointsCount++;
            }
        }

        $projectName = $this->deriveProjectName($sourceName);

        return [
            'project_name' => $projectName,
            'elements_count' => count($elements),
            'start_screen_guid' => $startGuid,
            'screens' => $rawScreens,
            'warnings' => $warnings,
            'unsupported_controls' => $unsupportedControls,
            'stats' => [
                'screens' => count($rawScreens) - $replacedSystemScreens,
                'options' => $optionsCount,
                'branches' => $branchesCount,
                'save_buttons' => $saveButtonsCount,
                'return_points' => $returnPointsCount,
                'warnings' => count($warnings),
                'unsupported' => count($unsupportedControls),
                'replaced_system_screens' => $replacedSystemScreens,
            ],
        ];
    }

    /**
     * Convert a 32-hex-char Windows little-endian binary GUID into canonical {XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX}.
     */
    public function decodeWindowsGuid(string $hex): ?string
    {
        $clean = strtoupper((string) preg_replace('/[^0-9A-Fa-f]/', '', $hex));

        if (strlen($clean) !== 32) {
            return null;
        }

        $bytes = str_split($clean, 2);

        $data1 = $bytes[3].$bytes[2].$bytes[1].$bytes[0];
        $data2 = $bytes[5].$bytes[4];
        $data3 = $bytes[7].$bytes[6];
        $data4 = $bytes[8].$bytes[9];
        $data5 = $bytes[10].$bytes[11].$bytes[12].$bytes[13].$bytes[14].$bytes[15];

        return "{{$data1}-{$data2}-{$data3}-{$data4}-{$data5}}";
    }

    /**
     * Normalize any textual GUID (with or without braces/hyphens) to uppercase {XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX}.
     */
    public function normalizeGuid(string $raw): ?string
    {
        $clean = strtoupper((string) preg_replace('/[^0-9A-Fa-f]/', '', $raw));

        if (strlen($clean) !== 32) {
            return null;
        }

        return '{'
            .substr($clean, 0, 8).'-'
            .substr($clean, 8, 4).'-'
            .substr($clean, 12, 4).'-'
            .substr($clean, 16, 4).'-'
            .substr($clean, 20, 12)
            .'}';
    }

    /**
     * Decode Translate__Elements (concatenated 32-hex-char Windows GUIDs).
     *
     * @return list<string>
     */
    public function decodeElementsList(string $rawHex): array
    {
        $clean = strtoupper((string) preg_replace('/\s+/', '', $rawHex));

        if ($clean === '') {
            return [];
        }

        $guids = [];
        $chunks = str_split($clean, 32);

        foreach ($chunks as $chunk) {
            if (strlen($chunk) !== 32) {
                continue;
            }
            $guid = $this->decodeWindowsGuid($chunk);
            if ($guid !== null && $guid !== self::ZERO_GUID) {
                $guids[] = $guid;
            }
        }

        return $guids;
    }

    /**
     * Decode Translate__Links (concatenated 64-hex-char pairs: element GUID + target screen GUID).
     *
     * @return array<string, string> Map of normalized element GUID => target screen GUID
     */
    public function decodeLinksMap(string $rawHex): array
    {
        $clean = strtoupper((string) preg_replace('/\s+/', '', $rawHex));

        if ($clean === '') {
            return [];
        }

        $links = [];
        $chunks = str_split($clean, 64);

        foreach ($chunks as $chunk) {
            if (strlen($chunk) !== 64) {
                continue;
            }
            $elementGuid = $this->decodeWindowsGuid(substr($chunk, 0, 32));
            $targetGuid = $this->decodeWindowsGuid(substr($chunk, 32, 32));

            if ($elementGuid === null || $elementGuid === self::ZERO_GUID) {
                continue;
            }

            if ($targetGuid !== null && $targetGuid !== self::ZERO_GUID) {
                $links[$elementGuid] = $targetGuid;
            }
        }

        return $links;
    }

    private function loadSafeXml(string $xml, string $label): DOMDocument
    {
        if (strlen($xml) === 0) {
            throw new RuntimeException("El archivo {$label} está vacío.");
        }

        if (strlen($xml) > self::MAX_XML_BYTES) {
            throw new RuntimeException("El archivo {$label} supera el tamaño máximo permitido (16 MB).");
        }

        $normalized = $this->normalizeXmlEncoding($xml);

        // Block DTD and entity declarations explicitly to prevent XXE/billion-laughs attacks.
        if (preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', $normalized) === 1) {
            throw new RuntimeException("El archivo {$label} contiene declaraciones DTD o entidades externas no permitidas.");
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->resolveExternals = false;
        $doc->substituteEntities = false;

        $previousErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $loaded = $doc->loadXML($normalized, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);

        $error = libxml_get_last_error();
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrors);

        if (! $loaded) {
            $detail = $error !== false ? trim($error->message) : 'formato XML inválido';
            throw new RuntimeException("No se pudo leer {$label}: {$detail}");
        }

        return $doc;
    }

    private function normalizeXmlEncoding(string $xml): string
    {
        // Strip UTF-8 BOM
        if (str_starts_with($xml, "\xEF\xBB\xBF")) {
            return substr($xml, 3);
        }

        // Convert UTF-16LE BOM
        if (str_starts_with($xml, "\xFF\xFE")) {
            $converted = mb_convert_encoding(substr($xml, 2), 'UTF-8', 'UTF-16LE');

            return $this->replaceXmlEncodingDecl($converted);
        }

        // Convert UTF-16BE BOM
        if (str_starts_with($xml, "\xFE\xFF")) {
            $converted = mb_convert_encoding(substr($xml, 2), 'UTF-8', 'UTF-16BE');

            return $this->replaceXmlEncodingDecl($converted);
        }

        // Convert legacy Windows-1252 / ISO-8859-1 if declared or not valid UTF-8
        if (! mb_check_encoding($xml, 'UTF-8')) {
            $converted = mb_convert_encoding($xml, 'UTF-8', 'Windows-1252');

            return $this->replaceXmlEncodingDecl($converted);
        }

        return $xml;
    }

    private function replaceXmlEncodingDecl(string $xml): string
    {
        return (string) preg_replace(
            '/(<\?xml[^>]*encoding=["\'])[^"\']*(["\'])/i',
            '${1}UTF-8${2}',
            $xml,
            1
        );
    }

    /**
     * Extract Id => Name map from Elements.xml (List/Items or any node with Id and Name).
     *
     * @return array<string, string>
     */
    private function parseElements(DOMDocument $doc): array
    {
        $xpath = new DOMXPath($doc);
        $map = [];

        $nodes = $xpath->query('//List/Items/*');
        if ($nodes === false || $nodes->length === 0) {
            $nodes = $xpath->query('//*[@Id and @Name] | //*[Id and Name]');
        }

        if ($nodes === false) {
            return $map;
        }

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $rawId = $this->readNodeValue($node, 'Id');
            $name = trim($this->readNodeValue($node, 'Name'));

            if ($rawId === '') {
                continue;
            }

            $guid = $this->normalizeGuid($rawId);
            if ($guid === null || $guid === self::ZERO_GUID) {
                continue;
            }

            $map[$guid] = $name !== '' ? $name : $guid;
        }

        return $map;
    }

    /**
     * @param  array<string, string>  $elements
     * @param  list<array{level: string, screen: string, message: string, code: string}>  $warnings
     * @param  list<array{screen: string, guid: string, name: string}>  $unsupportedControls
     * @return list<array<string, mixed>>
     */
    private function parseScreens(
        DOMDocument $doc,
        array $elements,
        array &$warnings,
        array &$unsupportedControls
    ): array {
        $xpath = new DOMXPath($doc);
        $screenNodes = $xpath->query('//*[@DataClass="TctScreen"] | //*[DataClass="TctScreen"]');

        if ($screenNodes === false || $screenNodes->length === 0) {
            return [];
        }

        $screens = [];
        $order = 0;
        $knownScreenGuids = [];

        foreach ($screenNodes as $screenNode) {
            if (! $screenNode instanceof DOMElement) {
                continue;
            }

            $screenGuid = $this->normalizeGuid($this->readNodeValue($screenNode, 'Id'));
            if ($screenGuid !== null) {
                $knownScreenGuids[$screenGuid] = true;
            }
        }

        foreach ($screenNodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $rawId = $this->readNodeValue($node, 'Id');
            $guid = $this->normalizeGuid($rawId);

            if ($guid === null) {
                $warnings[] = [
                    'level' => 'warning',
                    'screen' => "Pantalla #{$order}",
                    'code' => 'missing_screen_id',
                    'message' => 'Se omitió una pantalla TctScreen sin identificador GUID válido.',
                ];
                continue;
            }

            $rawTitle = trim($this->readNodeValue($node, 'Name'));
            if ($rawTitle === '') {
                $rawTitle = trim($this->readNodeValue($node, 'Caption'));
            }
            if ($rawTitle === '') {
                $rawTitle = trim($this->readNodeValue($node, 'Title'));
            }
            $title = $rawTitle !== '' ? $rawTitle : 'Pantalla '.($order + 1);

            $controls = $this->findControls($node);

            $screenType = null;
            $helpText = '';
            $options = [];
            $nextScreenGuid = null;
            $saveScreenGuid = null;
            $hasSaveControl = false;
            $hasCoverText = false;
            $recognizedControls = [];
            $sourceControls = [];
            $saveButtons = [];
            $unknownControl = null;
            $listControlIndex = $this->findListControlIndex($controls, $elements);
            $minValue = null;
            $maxValue = null;

            $screenNextRaw = $this->readNodeValue($node, 'Translate__NextScreenId');
            $screenSkipRaw = $this->readNodeValue($node, 'Translate__SkipScreenId');
            $screenNextGuid = $this->resolveTranslatedScreenGuid($screenNextRaw, $knownScreenGuids);
            $screenSkipGuid = $this->resolveTranslatedScreenGuid($screenSkipRaw, $knownScreenGuids);
            $nextScreenGuid = $screenNextGuid ?? $screenSkipGuid;

            foreach ($controls as $controlIndex => $control) {
                $rawType = $this->readNodeValue($control, 'Type');
                $typeGuid = $this->normalizeGuid($rawType);
                $prefix = $typeGuid !== null ? substr($typeGuid, 1, 8) : '';

                $controlName = trim($this->readNodeValue($control, 'Caption'))
                    ?: trim($this->readNodeValue($control, 'Name'))
                    ?: trim($this->readNodeValue($control, 'Text'));
                $rawElements = $this->readNodeValue($control, 'Translate__Elements');
                $elementGuids = $this->decodeElementsForKnown($rawElements, $elements);
                $hasRecognizedElements = $elementGuids !== [];
                $cleanElements = strtoupper((string) preg_replace('/\s+/', '', $rawElements));
                $hasElementPayload = $cleanElements !== '' && trim($cleanElements, '0') !== '';
                $rawLinks = $this->readNodeValue($control, 'Translate__Links');
                $sourceControl = [
                    'type_guid' => $typeGuid ?? $rawType,
                    'type' => $typeGuid !== null ? substr($typeGuid, 1, 8) : '',
                    'name' => $controlName,
                    'has_elements' => $hasRecognizedElements,
                ];

                if ($prefix === self::CONTROL_NAV) {
                    $sourceControl['kind'] = 'navigation';
                    $recognizedControls[] = 'navigation';
                    $nextRaw = $this->readNodeValue($control, 'Translate__NextScreenId');
                    $skipRaw = $this->readNodeValue($control, 'Translate__SkipScreenId');
                    $nextCandidate = $this->resolveTranslatedScreenGuid($nextRaw, $knownScreenGuids);
                    $skipCandidate = $this->resolveTranslatedScreenGuid($skipRaw, $knownScreenGuids);
                    if ($nextCandidate !== null && $nextCandidate !== self::ZERO_GUID) {
                        $nextScreenGuid = $nextCandidate;
                    } elseif ($skipCandidate !== null && $skipCandidate !== self::ZERO_GUID) {
                        $nextScreenGuid = $skipCandidate;
                    } elseif (
                        (preg_replace('/\s+/', '', $nextRaw) !== '' && $nextCandidate === null)
                        || (preg_replace('/\s+/', '', $skipRaw) !== '' && $skipCandidate === null)
                    ) {
                        $warnings[] = [
                            'level' => 'warning',
                            'screen' => $title,
                            'code' => 'unrecognized_navigation_link',
                            'message' => "No se reconoció el destino de Translate__NextScreenId/Translate__SkipScreenId en «{$controlName}». Se conserva sin destino.",
                        ];
                    }
                } elseif ($prefix === self::CONTROL_SAVE) {
                    $sourceControl['kind'] = 'save';
                    $recognizedControls[] = 'save';
                    $hasSaveControl = true;
                    $saveRaw = $this->readNodeValue($control, 'Translate__SaveScreenId');
                    $candidate = $this->resolveTranslatedScreenGuid($saveRaw, $knownScreenGuids);
                    if ($candidate !== null && $candidate !== self::ZERO_GUID) {
                        $saveScreenGuid = $candidate;
                    } elseif (preg_replace('/\s+/', '', $saveRaw) !== '' && $candidate === null) {
                        $warnings[] = [
                            'level' => 'warning',
                            'screen' => $title,
                            'code' => 'unrecognized_save_link',
                            'message' => "No se reconoció Translate__SaveScreenId del botón «{$controlName}». Se conserva sin destino.",
                        ];
                    }
                    $saveButtons[] = [
                        'source_guid' => $this->normalizeControlGuid($control),
                        'source_type' => $typeGuid,
                        'label' => $controlName !== '' ? $controlName : 'Guardar',
                        'color' => $this->readButtonColor($control),
                        'target_screen_guid' => $candidate !== null && $candidate !== self::ZERO_GUID ? $candidate : null,
                        'target_screen_title' => null,
                    ];
                } elseif ($prefix === self::CONTROL_COVER_TEXT) {
                    $sourceControl['kind'] = 'cover_text';
                    $recognizedControls[] = 'cover_text';
                    $hasCoverText = true;
                    if ($controlName !== '') {
                        $helpText = $helpText === '' ? $controlName : $helpText."\n".$controlName;
                    }
                    if ($screenType === null) {
                        $screenType = FormScreen::TYPE_START;
                    }
                } elseif ($controlIndex === $listControlIndex) {
                    $sourceControl['kind'] = 'list';
                    $recognizedControls[] = 'list';
                    $multiSelect = strtolower(trim($this->readNodeValue($control, 'MultiSelect')));
                    $hasNumericDetail = $this->isListWithNumericDetail($control);

                    if ($hasNumericDetail) {
                        $screenType = FormScreen::TYPE_SINGLE_CHOICE_WITH_NUMBER;
                        $minValue = $this->readDecimalProperty($control, ['KeypadMinValue', 'MinValue', 'MinimumValue']);
                        $maxValue = $this->readDecimalProperty($control, ['KeypadMaxValue', 'MaxValue', 'MaximumValue']);
                    } elseif ($multiSelect === 'true' || $multiSelect === '1') {
                        $screenType = FormScreen::TYPE_MULTIPLE_CHOICE;
                    } else {
                        $screenType = FormScreen::TYPE_SINGLE_CHOICE;
                    }

                    if ($hasElementPayload && ! $hasRecognizedElements) {
                        $warnings[] = [
                            'level' => 'warning',
                            'screen' => $title,
                            'code' => 'unrecognized_option_elements',
                            'message' => "El control «{$controlName}» contiene Translate__Elements, pero no se pudieron relacionar sus elementos con Elements.xml. Se conserva como lista vacía, no como número.",
                        ];
                    }

                    $linksMap = $this->decodeLinksForKnown($rawLinks, $elements, $knownScreenGuids);
                    $cleanLinks = (string) preg_replace('/\s+/', '', $rawLinks);
                    $isZeroLinksPayload = $cleanLinks !== '' && trim($cleanLinks, '0') === '';
                    if ($cleanLinks !== '' && ! $isZeroLinksPayload && (strlen($cleanLinks) % 64 !== 0 || $linksMap === [])) {
                        $warnings[] = [
                            'level' => 'warning',
                            'screen' => $title,
                            'code' => 'unrecognized_option_link',
                            'message' => "No se reconoció Translate__Links de «{$controlName}». Se conserva el Type y el nombre sin adivinar el destino.",
                        ];
                    }

                    $existingOptionGuids = array_fill_keys(
                        array_map(
                            static fn (array $option): string => (string) ($option['guid'] ?? ''),
                            $options
                        ),
                        true
                    );

                    foreach ($elementGuids as $elGuid) {
                        if (isset($existingOptionGuids[$elGuid])) {
                            continue;
                        }

                        $label = $elements[$elGuid] ?? null;
                        if ($label === null) {
                            $warnings[] = [
                                'level' => 'warning',
                                'screen' => $title,
                                'code' => 'missing_element',
                                'message' => "No se encontró el elemento {$elGuid} en Elements.xml.",
                            ];
                            $label = 'Elemento '.$elGuid;
                        }

                        $options[] = [
                            'guid' => $elGuid,
                            'label' => $label,
                            'target_screen_guid' => $linksMap[$elGuid] ?? null,
                            'target_screen_title' => null,
                        ];
                        $existingOptionGuids[$elGuid] = true;
                    }

                    if ($helpText === '' && $controlName !== '' && $controlName !== $title) {
                        $helpText = $controlName;
                    }
                } elseif ($prefix === self::CONTROL_DATE) {
                    $sourceControl['kind'] = 'date';
                    $recognizedControls[] = 'date';
                    if (! in_array($screenType, [
                        FormScreen::TYPE_SINGLE_CHOICE,
                        FormScreen::TYPE_SINGLE_CHOICE_WITH_NUMBER,
                        FormScreen::TYPE_MULTIPLE_CHOICE,
                        FormScreen::TYPE_LIST_WITH_QUANTITIES,
                    ], true)) {
                        $screenType = FormScreen::TYPE_DATE;
                    }
                    if ($helpText === '' && $controlName !== '' && $controlName !== $title) {
                        $helpText = $controlName;
                    }
                } elseif ($prefix === self::CONTROL_NUMBER) {
                    $sourceControl['kind'] = 'number';
                    $recognizedControls[] = 'number';
                    $controlMinValue = $this->readDecimalProperty($control, ['MinValue', 'MinimumValue']);
                    $controlMaxValue = $this->readDecimalProperty($control, ['MaxValue', 'MaximumValue']);
                    if ($controlMinValue !== null) {
                        $minValue = $controlMinValue;
                    }
                    if ($controlMaxValue !== null) {
                        $maxValue = $controlMaxValue;
                    }
                    if (! in_array($screenType, [
                        FormScreen::TYPE_SINGLE_CHOICE,
                        FormScreen::TYPE_SINGLE_CHOICE_WITH_NUMBER,
                        FormScreen::TYPE_MULTIPLE_CHOICE,
                        FormScreen::TYPE_LIST_WITH_QUANTITIES,
                    ], true)) {
                        $screenType = FormScreen::TYPE_NUMBER;
                    }
                    if ($helpText === '' && $controlName !== '' && $controlName !== $title) {
                        $helpText = $controlName;
                    }
                } elseif ($prefix === self::CONTROL_TEXT) {
                    $sourceControl['kind'] = 'text';
                    $recognizedControls[] = 'text';
                    if (! in_array($screenType, [
                        FormScreen::TYPE_SINGLE_CHOICE,
                        FormScreen::TYPE_SINGLE_CHOICE_WITH_NUMBER,
                        FormScreen::TYPE_MULTIPLE_CHOICE,
                        FormScreen::TYPE_LIST_WITH_QUANTITIES,
                    ], true)) {
                        $screenType = FormScreen::TYPE_TEXT;
                    }
                    if ($helpText === '' && $controlName !== '' && $controlName !== $title) {
                        $helpText = $controlName;
                    }
                } elseif ($prefix === self::CONTROL_IMAGE) {
                    $sourceControl['kind'] = 'image';
                    $recognizedControls[] = 'image';
                    if (! $hasCoverText && $screenType === null) {
                        $screenType = FormScreen::TYPE_PHOTO;
                    }
                    if ($helpText === '' && $controlName !== '' && $controlName !== $title) {
                        $helpText = $controlName;
                    }
                } elseif ($prefix === self::CONTROL_LIST || $hasRecognizedElements || $hasElementPayload) {
                    $sourceControl['kind'] = 'secondary_list';
                    $recognizedControls[] = 'list';
                } elseif ($rawType !== '' && $typeGuid !== self::ZERO_GUID) {
                    $sourceControl['kind'] = 'unknown';
                    $unknownControl ??= $sourceControl;
                    $unsupportedControls[] = [
                        'screen' => $title,
                        'guid' => $typeGuid ?? $rawType,
                        'name' => $controlName !== '' ? $controlName : 'Control sin nombre',
                    ];
                    $warnings[] = [
                        'level' => 'warning',
                        'screen' => $title,
                        'code' => 'unsupported_control',
                        'message' => 'Control no soportado ('.($typeGuid ?? $rawType).')'
                            .($controlName !== '' ? " «{$controlName}»" : '').'. No fue ignorado en silencio.',
                    ];
                }

                $sourceControls[] = $sourceControl;
            }

            // If a cover screen has decorative image(s) (A25E984A) and cover text (F4D19E36) with no input control, keep it as start.
            if ($hasCoverText && $screenType === FormScreen::TYPE_PHOTO) {
                $screenType = FormScreen::TYPE_START;
            }

            if ($screenType === null && $hasSaveControl) {
                $screenType = FormScreen::TYPE_SAVE;
            }

            if ($screenType === null) {
                $screenType = $hasCoverText ? FormScreen::TYPE_START : FormScreen::TYPE_UNKNOWN;
                $warnings[] = [
                    'level' => 'warning',
                    'screen' => $title,
                    'code' => 'unknown_screen_type',
                    'message' => $unknownControl !== null
                        ? "Type {$unknownControl['type_guid']} — {$unknownControl['name']}. Se conserva como control no reconocido."
                        : 'La pantalla no contiene un Type reconocido. Se conserva como control no reconocido.',
                ];
            }

            $allOptionsHaveTargets = $options !== [];
            foreach ($options as $option) {
                if ($option['target_screen_guid'] === null) {
                    $allOptionsHaveTargets = false;
                    break;
                }
            }

            if (
                in_array($screenType, [
                    FormScreen::TYPE_SINGLE_CHOICE,
                    FormScreen::TYPE_SINGLE_CHOICE_WITH_NUMBER,
                    FormScreen::TYPE_MULTIPLE_CHOICE,
                    FormScreen::TYPE_LIST_WITH_QUANTITIES,
                ], true)
                && $allOptionsHaveTargets
            ) {
                $nextScreenGuid = null;
            }

            $screens[] = [
                'order' => $order,
                'guid' => $guid,
                'title' => $title,
                'type' => $screenType,
                'type_label' => FormScreen::TYPE_OPTIONS[$screenType] ?? $screenType,
                'source_type' => $unknownControl['type_guid'] ?? null,
                'source_name' => $unknownControl['name'] ?? $title,
                'help_text' => $helpText,
                'options' => $options,
                'min_value' => $minValue,
                'max_value' => $maxValue,
                'next_screen_guid' => $nextScreenGuid,
                'next_screen_title' => null,
                'save_screen_guid' => $saveScreenGuid,
                'save_buttons' => $saveButtons,
                'has_save_control' => $hasSaveControl,
                'is_return_point' => false,
                'controls' => array_values(array_unique($recognizedControls)),
                'source_controls' => $sourceControls,
                'links_resolved' => [],
            ];

            $order++;
        }

        return $screens;
    }

    /**
     * Recursively find control elements inside a TctScreen node (supports Controls, List/Items, nested panels).
     *
     * @return list<DOMElement>
     */
    private function findControls(DOMElement $screenNode): array
    {
        $controls = [];
        $this->collectControls($screenNode, $controls);

        return $controls;
    }

    /**
     * @param  list<DOMElement>  $controls
     */
    private function collectControls(DOMElement $node, array &$controls): void
    {
        foreach ($node->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            // Never descend into a nested TctScreen definition.
            if (strcasecmp($this->readNodeValue($child, 'DataClass'), 'TctScreen') === 0) {
                continue;
            }

            if ($this->looksLikeControl($child)) {
                $controls[] = $child;
            }

            $this->collectControls($child, $controls);
        }
    }

    private function looksLikeControl(DOMElement $element): bool
    {
        return $this->readNodeValue($element, 'Type') !== '';
    }

    /**
     * @param  list<DOMElement>  $controls
     * @param  array<string, string>  $elements
     */
    private function findListControlIndex(array $controls, array $elements): ?int
    {
        foreach ($controls as $index => $control) {
            $typeGuid = $this->normalizeGuid($this->readNodeValue($control, 'Type'));

            if ($typeGuid !== null && substr($typeGuid, 1, 8) === self::CONTROL_LIST) {
                return $index;
            }
        }

        foreach ($controls as $index => $control) {
            $typeGuid = $this->normalizeGuid($this->readNodeValue($control, 'Type'));
            $prefix = $typeGuid !== null ? substr($typeGuid, 1, 8) : '';

            if (in_array($prefix, [
                self::CONTROL_NAV,
                self::CONTROL_SAVE,
                self::CONTROL_COVER_TEXT,
                self::CONTROL_IMAGE,
            ], true)) {
                continue;
            }

            $rawElements = $this->readNodeValue($control, 'Translate__Elements');
            $cleanElements = strtoupper((string) preg_replace('/\s+/', '', $rawElements));

            if (
                $this->decodeElementsForKnown($rawElements, $elements) !== []
                || ($cleanElements !== '' && trim($cleanElements, '0') !== '')
            ) {
                return $index;
            }
        }

        return null;
    }

    private function isListWithNumericDetail(DOMElement $control): bool
    {
        $listMode = strtolower(trim($this->readNodeValue($control, 'ListMode')));
        $detailsOnDown = strtolower(trim($this->readNodeValue($control, 'DetailsOnDown')));

        return $listMode === '5' && in_array($detailsOnDown, ['true', '1'], true);
    }

    /**
     * @param  list<string>  $names
     */
    private function readDecimalProperty(DOMElement $control, array $names): ?float
    {
        foreach ($names as $name) {
            $value = trim($this->readNodeValue($control, $name));

            if ($value !== '' && is_numeric($value)) {
                return (float) $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, bool>  $knownScreenGuids
     */
    private function resolveTranslatedScreenGuid(string $raw, array $knownScreenGuids): ?string
    {
        if (trim($raw) === '') {
            return null;
        }

        $clean = strtoupper((string) preg_replace('/[^0-9A-Fa-f]/', '', $raw));
        if (strlen($clean) !== 32) {
            return $this->normalizeGuid($raw);
        }

        $textual = $this->normalizeGuid($raw);
        $windows = $this->decodeWindowsGuid($raw);
        $knownMatches = array_values(array_filter(
            [$textual, $windows],
            fn (?string $guid): bool => $guid !== null && isset($knownScreenGuids[$guid]) && $guid !== self::ZERO_GUID
        ));
        $knownMatches = array_values(array_unique($knownMatches));

        if (count($knownMatches) === 1) {
            return $knownMatches[0];
        }

        if ($windows === self::ZERO_GUID && ($textual === self::ZERO_GUID || $textual === null)) {
            return null;
        }

        return $windows !== self::ZERO_GUID ? $windows : $textual;
    }

    /**
     * @param  array<string, string>  $elements
     * @return list<string>
     */
    private function decodeElementsForKnown(string $rawHex, array $elements): array
    {
        $clean = strtoupper((string) preg_replace('/\s+/', '', $rawHex));
        if ($clean === '') {
            return [];
        }

        $result = [];
        foreach (str_split($clean, 32) as $chunk) {
            if (strlen($chunk) !== 32) {
                continue;
            }

            $matches = array_values(array_unique(array_filter(
                [$this->decodeWindowsGuid($chunk), $this->normalizeGuid($chunk)],
                fn (?string $guid): bool => $guid !== null && isset($elements[$guid])
            )));

            if (count($matches) === 1) {
                $result[] = $matches[0];
            }
        }

        return array_values(array_unique($result));
    }

    /**
     * @param  array<string, string>  $elements
     * @param  array<string, bool>  $knownScreenGuids
     * @return array<string, string>
     */
    private function decodeLinksForKnown(string $rawHex, array $elements, array $knownScreenGuids): array
    {
        $clean = strtoupper((string) preg_replace('/\s+/', '', $rawHex));
        if ($clean === '') {
            return [];
        }

        $links = [];
        foreach (str_split($clean, 64) as $chunk) {
            if (strlen($chunk) !== 64) {
                continue;
            }

            $first = $this->guidCandidates(substr($chunk, 0, 32));
            $second = $this->guidCandidates(substr($chunk, 32, 32));
            $resolved = [];

            foreach ($first as $elementGuid) {
                foreach ($second as $screenGuid) {
                    if (isset($elements[$elementGuid], $knownScreenGuids[$screenGuid])) {
                        $resolved[] = [$elementGuid, $screenGuid];
                    }
                }
            }

            foreach ($second as $elementGuid) {
                foreach ($first as $screenGuid) {
                    if (isset($elements[$elementGuid], $knownScreenGuids[$screenGuid])) {
                        $resolved[] = [$elementGuid, $screenGuid];
                    }
                }
            }

            $resolved = array_values(array_unique(
                $resolved,
                SORT_REGULAR
            ));

            if (count($resolved) === 1) {
                [$elementGuid, $screenGuid] = $resolved[0];
                if (! isset($links[$elementGuid])) {
                    $links[$elementGuid] = $screenGuid;
                }
            }
        }

        return $links;
    }

    /**
     * @return list<string>
     */
    private function guidCandidates(string $raw): array
    {
        return array_values(array_unique(array_filter([
            $this->decodeWindowsGuid($raw),
            $this->normalizeGuid($raw),
        ], fn (?string $guid): bool => $guid !== null && $guid !== self::ZERO_GUID)));
    }

    private function normalizeControlGuid(DOMElement $control): ?string
    {
        foreach (['Id', 'GUID', 'Guid', 'ElementId', 'Translate__ElementId'] as $name) {
            $guid = $this->normalizeGuid($this->readNodeValue($control, $name));
            if ($guid !== null && $guid !== self::ZERO_GUID) {
                return $guid;
            }
        }

        return null;
    }

    private function readButtonColor(DOMElement $control): ?string
    {
        foreach (['BackColor', 'BackgroundColor', 'FillColor', 'Color', 'ForeColor'] as $name) {
            $value = trim($this->readNodeValue($control, $name));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    private function readNodeValue(DOMElement $element, string $name): string
    {
        if ($element->hasAttribute($name)) {
            return trim($element->getAttribute($name));
        }

        // Case-insensitive attribute fallback
        foreach ($element->attributes as $attr) {
            if (strcasecmp($attr->name, $name) === 0) {
                return trim($attr->value);
            }
        }

        // Direct child element match (case-insensitive)
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMNode && strcasecmp($child->nodeName, $name) === 0) {
                return trim($child->textContent);
            }
        }

        return '';
    }

    private function deriveProjectName(string $sourceName): string
    {
        $base = pathinfo(trim($sourceName), PATHINFO_FILENAME);
        $base = trim((string) preg_replace('/[_-]+/', ' ', $base));

        if ($base === '') {
            return 'Proyecto importado de CyberTracker';
        }

        return mb_substr($base, 0, 120);
    }

    private function normalizeComparableTitle(string $value): string
    {
        $value = trim(mb_strtolower($value));
        $value = str_replace(
            ['á', 'é', 'í', 'ó', 'ú', 'ñ'],
            ['a', 'e', 'i', 'o', 'u', 'n'],
            $value
        );

        return (string) preg_replace('/[^a-z0-9]+/', '', $value);
    }
}
