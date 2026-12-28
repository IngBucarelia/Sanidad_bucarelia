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
     *     stats: array{screens: int, options: int, branches: int, return_points: int, warnings: int, unsupported: int}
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

        // Resolve save return points (Translate__SaveScreenId)
        $returnTargetGuids = [];
        foreach ($rawScreens as $screen) {
            if ($screen['save_screen_guid'] !== null && isset($screensByGuid[$screen['save_screen_guid']])) {
                $returnTargetGuids[$screen['save_screen_guid']] = true;
            }
        }

        // Track incoming references to identify the start screen
        $referencedGuids = [];
        foreach ($rawScreens as &$screen) {
            $screen['is_return_point'] = isset($returnTargetGuids[$screen['guid']]);

            if ($screen['next_screen_guid'] !== null) {
                if (isset($screensByGuid[$screen['next_screen_guid']])) {
                    $referencedGuids[$screen['next_screen_guid']] = true;
                } else {
                    $warnings[] = [
                        'level' => 'warning',
                        'screen' => $screen['title'],
                        'code' => 'missing_next_screen',
                        'message' => "La navegación apunta a una pantalla inexistente ({$screen['next_screen_guid']}).",
                    ];
                    $screen['next_screen_guid'] = null;
                }
            }

            if ($screen['save_screen_guid'] !== null && ! isset($screensByGuid[$screen['save_screen_guid']])) {
                $warnings[] = [
                    'level' => 'warning',
                    'screen' => $screen['title'],
                    'code' => 'missing_save_screen',
                    'message' => "El punto de retorno apunta a una pantalla inexistente ({$screen['save_screen_guid']}).",
                ];
                $screen['save_screen_guid'] = null;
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
                $referencedGuids[$target] = true;
                $option['target_screen_title'] = $screensByGuid[$target]['title'];
                $validLinks[] = [
                    'option_guid' => $option['guid'],
                    'option_label' => $option['label'],
                    'target_guid' => $target,
                    'target_title' => $screensByGuid[$target]['title'],
                ];
            }
            unset($option);

            $screen['links_resolved'] = $validLinks;
        }
        unset($screen);

        // Pick start screen: prefer unreferenced cover screen, then first unreferenced screen, then first screen.
        $startGuid = null;
        foreach ($rawScreens as $screen) {
            if (! isset($referencedGuids[$screen['guid']]) && $screen['type'] === FormScreen::TYPE_START) {
                $startGuid = $screen['guid'];
                break;
            }
        }
        if ($startGuid === null) {
            foreach ($rawScreens as $screen) {
                if (! isset($referencedGuids[$screen['guid']])) {
                    $startGuid = $screen['guid'];
                    break;
                }
            }
        }
        if ($startGuid === null) {
            $startGuid = $rawScreens[0]['guid'];
        }

        // Compute stats
        $optionsCount = 0;
        $branchesCount = 0;
        $returnPointsCount = 0;
        foreach ($rawScreens as $screen) {
            $optionsCount += count($screen['options']);
            $branchesCount += count($screen['links_resolved']);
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
                'screens' => count($rawScreens),
                'options' => $optionsCount,
                'branches' => $branchesCount,
                'return_points' => $returnPointsCount,
                'warnings' => count($warnings),
                'unsupported' => count($unsupportedControls),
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

            foreach ($controls as $control) {
                $rawType = $this->readNodeValue($control, 'Type');
                $typeGuid = $this->normalizeGuid($rawType);
                $prefix = $typeGuid !== null ? substr($typeGuid, 1, 8) : '';

                $controlName = trim($this->readNodeValue($control, 'Caption'))
                    ?: trim($this->readNodeValue($control, 'Name'))
                    ?: trim($this->readNodeValue($control, 'Text'));

                if ($prefix === self::CONTROL_NAV) {
                    $recognizedControls[] = 'navigation';
                    $nextRaw = $this->readNodeValue($control, 'Translate__NextScreenId');
                    $skipRaw = $this->readNodeValue($control, 'Translate__SkipScreenId');
                    $candidate = $this->normalizeGuid($nextRaw) ?? $this->normalizeGuid($skipRaw);
                    if ($candidate !== null && $candidate !== self::ZERO_GUID) {
                        $nextScreenGuid = $candidate;
                    }
                } elseif ($prefix === self::CONTROL_SAVE) {
                    $recognizedControls[] = 'save';
                    $hasSaveControl = true;
                    $saveRaw = $this->readNodeValue($control, 'Translate__SaveScreenId');
                    $candidate = $this->normalizeGuid($saveRaw);
                    if ($candidate !== null && $candidate !== self::ZERO_GUID) {
                        $saveScreenGuid = $candidate;
                    }
                } elseif ($prefix === self::CONTROL_COVER_TEXT) {
                    $recognizedControls[] = 'cover_text';
                    $hasCoverText = true;
                    if ($controlName !== '') {
                        $helpText = $helpText === '' ? $controlName : $helpText."\n".$controlName;
                    }
                    if ($screenType === null) {
                        $screenType = FormScreen::TYPE_START;
                    }
                } elseif ($prefix === self::CONTROL_LIST) {
                    $recognizedControls[] = 'list';
                    $listMode = trim($this->readNodeValue($control, 'ListMode'));
                    $multiSelect = strtolower(trim($this->readNodeValue($control, 'MultiSelect')));

                    if ($listMode === '4') {
                        $screenType = FormScreen::TYPE_LIST_WITH_QUANTITIES;
                    } elseif ($multiSelect === 'true' || $multiSelect === '1' || $listMode === '1' || $listMode === '2') {
                        $screenType = FormScreen::TYPE_MULTIPLE_CHOICE;
                    } else {
                        $screenType = FormScreen::TYPE_SINGLE_CHOICE;
                    }

                    $elementGuids = $this->decodeElementsList($this->readNodeValue($control, 'Translate__Elements'));
                    $linksMap = $this->decodeLinksMap($this->readNodeValue($control, 'Translate__Links'));

                    foreach ($elementGuids as $elGuid) {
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
                    }

                    // Check if Translate__Links references elements missing from Translate__Elements
                    foreach ($linksMap as $elGuid => $targetGuid) {
                        $exists = false;
                        foreach ($options as $opt) {
                            if ($opt['guid'] === $elGuid) {
                                $exists = true;
                                break;
                            }
                        }
                        if (! $exists) {
                            $label = $elements[$elGuid] ?? 'Elemento '.$elGuid;
                            $options[] = [
                                'guid' => $elGuid,
                                'label' => $label,
                                'target_screen_guid' => $targetGuid,
                                'target_screen_title' => null,
                            ];
                        }
                    }

                    if ($helpText === '' && $controlName !== '' && $controlName !== $title) {
                        $helpText = $controlName;
                    }
                } elseif ($prefix === self::CONTROL_DATE) {
                    $recognizedControls[] = 'date';
                    $screenType = FormScreen::TYPE_DATE;
                    if ($helpText === '' && $controlName !== '' && $controlName !== $title) {
                        $helpText = $controlName;
                    }
                } elseif ($prefix === self::CONTROL_NUMBER) {
                    $recognizedControls[] = 'number';
                    $screenType = FormScreen::TYPE_NUMBER;
                    if ($helpText === '' && $controlName !== '' && $controlName !== $title) {
                        $helpText = $controlName;
                    }
                } elseif ($prefix === self::CONTROL_TEXT) {
                    $recognizedControls[] = 'text';
                    $screenType = FormScreen::TYPE_TEXT;
                    if ($helpText === '' && $controlName !== '' && $controlName !== $title) {
                        $helpText = $controlName;
                    }
                } elseif ($prefix === self::CONTROL_IMAGE) {
                    $recognizedControls[] = 'image';
                    if (! $hasCoverText && $screenType === null) {
                        $screenType = FormScreen::TYPE_PHOTO;
                    }
                    if ($helpText === '' && $controlName !== '' && $controlName !== $title) {
                        $helpText = $controlName;
                    }
                } elseif ($typeGuid !== null && $typeGuid !== self::ZERO_GUID) {
                    $unsupportedControls[] = [
                        'screen' => $title,
                        'guid' => $typeGuid,
                        'name' => $controlName !== '' ? $controlName : 'Control sin nombre',
                    ];
                    $warnings[] = [
                        'level' => 'warning',
                        'screen' => $title,
                        'code' => 'unsupported_control',
                        'message' => "Control no soportado ({$prefix})".($controlName !== '' ? " «{$controlName}»" : '').'. No fue ignorado en silencio.',
                    ];
                }
            }

            // If a cover screen has decorative image(s) (A25E984A) and cover text (F4D19E36) with no input control, keep it as start.
            if ($hasCoverText && $screenType === FormScreen::TYPE_PHOTO) {
                $screenType = FormScreen::TYPE_START;
            }

            if ($screenType === null) {
                $screenType = $hasCoverText ? FormScreen::TYPE_START : FormScreen::TYPE_TEXT;
                if (! $hasSaveControl && ! $hasCoverText) {
                    $detail = '';
                    if ($controls === []) {
                        $childTags = [];
                        foreach ($node->childNodes as $c) {
                            if ($c instanceof DOMElement) {
                                $childTags[] = $c->localName ?: $c->nodeName;
                            }
                        }
                        $uniqueTags = array_values(array_unique($childTags));
                        if ($uniqueTags !== []) {
                            $detail = ' (nodos hijos: '.implode(', ', array_slice($uniqueTags, 0, 8)).')';
                        }
                    }

                    $warnings[] = [
                        'level' => 'warning',
                        'screen' => $title,
                        'code' => 'fallback_screen_type',
                        'message' => 'La pantalla no tiene un control de entrada reconocido; se importará como texto/nota'.$detail.'.',
                    ];
                }
            }

            $screens[] = [
                'order' => $order,
                'guid' => $guid,
                'title' => $title,
                'type' => $screenType,
                'type_label' => FormScreen::TYPE_OPTIONS[$screenType] ?? $screenType,
                'help_text' => $helpText,
                'options' => $options,
                'next_screen_guid' => $nextScreenGuid,
                'save_screen_guid' => $saveScreenGuid,
                'has_save_control' => $hasSaveControl,
                'is_return_point' => false,
                'controls' => array_values(array_unique($recognizedControls)),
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
        $this->collectControls($screenNode, $controls, true);

        return $controls;
    }

    /**
     * @param  list<DOMElement>  $controls
     */
    private function collectControls(DOMElement $node, array &$controls, bool $isRoot = false): void
    {
        foreach ($node->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            // Never descend into a nested TctScreen definition.
            if (! $isRoot && strcasecmp($this->readNodeValue($child, 'DataClass'), 'TctScreen') === 0) {
                continue;
            }

            if ($this->looksLikeControl($child)) {
                $controls[] = $child;
            }

            $this->collectControls($child, $controls, false);
        }
    }

    private function looksLikeControl(DOMElement $element): bool
    {
        $rawType = $this->readNodeValue($element, 'Type');
        if ($rawType === '') {
            return false;
        }

        return $this->normalizeGuid($rawType) !== null;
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
}
