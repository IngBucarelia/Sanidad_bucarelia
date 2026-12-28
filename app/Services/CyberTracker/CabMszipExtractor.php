<?php

namespace App\Services\CyberTracker;

use RuntimeException;

class CabMszipExtractor
{
    public const MAX_ARCHIVE_BYTES = 52_428_800; // 50 MB

    public const MAX_FOLDER_BYTES = 33_554_432; // 32 MB

    public const MAX_XML_BYTES = 16_777_216; // 16 MB

    private const COMPRESS_NONE = 0;

    private const COMPRESS_MSZIP = 1;

    private const FLAG_PREV_CABINET = 0x0001;

    private const FLAG_NEXT_CABINET = 0x0002;

    private const FLAG_RESERVE_PRESENT = 0x0004;

    private const MAX_FILES = 2000;

    private const MAX_FOLDERS = 500;

    private const MAX_DATA_BLOCKS = 20000;

    /**
     * Extract Screens.xml and Elements.xml from a CyberTracker .ctx (MSZIP CAB) file.
     *
     * @return array{
     *     screens_xml: string,
     *     elements_xml: string,
     *     files: list<string>
     * }
     */
    public function extractStructure(string $binary): array
    {
        $length = strlen($binary);

        if ($length > self::MAX_ARCHIVE_BYTES) {
            throw new RuntimeException('El archivo .ctx supera el tamaño máximo permitido (50 MB).');
        }

        if ($length < 36 || substr($binary, 0, 4) !== 'MSCF') {
            throw new RuntimeException('El archivo no es un paquete CyberTracker (.ctx / CAB) válido.');
        }

        $header = unpack(
            'Vreserved1/VcbCabinet/Vreserved2/VcoffFiles/Vreserved3/CversionMinor/CversionMajor/vcFolders/vcFiles/vflags/vsetID/viCabinet',
            substr($binary, 4, 32)
        );

        if (! is_array($header)) {
            throw new RuntimeException('No se pudo leer la cabecera del archivo .ctx.');
        }

        $cbCabinet = (int) $header['cbCabinet'];
        $coffFiles = (int) $header['coffFiles'];
        $cFolders = (int) $header['cFolders'];
        $cFiles = (int) $header['cFiles'];
        $flags = (int) $header['flags'];

        if ($cbCabinet <= 0 || $cbCabinet > $length) {
            throw new RuntimeException('La cabecera del archivo .ctx indica un tamaño inválido.');
        }

        if ($cFolders <= 0 || $cFolders > self::MAX_FOLDERS || $cFiles <= 0 || $cFiles > self::MAX_FILES) {
            throw new RuntimeException('El archivo .ctx contiene una estructura de carpetas o archivos fuera de los límites permitidos.');
        }

        $offset = 36;
        $cbCFFolder = 0;
        $cbCFData = 0;

        if (($flags & self::FLAG_RESERVE_PRESENT) !== 0) {
            if ($offset + 4 > $length) {
                throw new RuntimeException('Cabecera reservada truncada en el archivo .ctx.');
            }
            $reserve = unpack('vcbCFHeader/CcbCFFolder/CcbCFData', substr($binary, $offset, 4));
            if (! is_array($reserve)) {
                throw new RuntimeException('No se pudo leer la reserva de cabecera del archivo .ctx.');
            }
            $offset += 4 + (int) $reserve['cbCFHeader'];
            $cbCFFolder = (int) $reserve['cbCFFolder'];
            $cbCFData = (int) $reserve['cbCFData'];
        }

        if (($flags & self::FLAG_PREV_CABINET) !== 0) {
            $offset = $this->skipNullTerminatedString($binary, $offset);
            $offset = $this->skipNullTerminatedString($binary, $offset);
        }

        if (($flags & self::FLAG_NEXT_CABINET) !== 0) {
            $offset = $this->skipNullTerminatedString($binary, $offset);
            $offset = $this->skipNullTerminatedString($binary, $offset);
        }

        // Read CFFOLDER entries
        $folders = [];
        for ($i = 0; $i < $cFolders; $i++) {
            if ($offset + 8 > $length) {
                throw new RuntimeException('Tabla de carpetas truncada en el archivo .ctx.');
            }
            $folder = unpack('VcoffCabStart/vcCFData/vtypeCompress', substr($binary, $offset, 8));
            if (! is_array($folder)) {
                throw new RuntimeException('No se pudo leer una carpeta del archivo .ctx.');
            }
            $folders[] = [
                'offset' => (int) $folder['coffCabStart'],
                'blocks' => (int) $folder['cCFData'],
                'compress' => ((int) $folder['typeCompress']) & 0x000F,
            ];
            $offset += 8 + $cbCFFolder;
        }

        // Read CFFILE entries
        $fileOffset = $coffFiles;
        $files = [];
        $allNames = [];

        for ($i = 0; $i < $cFiles; $i++) {
            if ($fileOffset + 16 > $length) {
                throw new RuntimeException('Tabla de archivos truncada en el archivo .ctx.');
            }
            $file = unpack('VcbFile/VuoffFolderStart/viFolder/vdate/vtime/vattribs', substr($binary, $fileOffset, 16));
            if (! is_array($file)) {
                throw new RuntimeException('No se pudo leer una entrada de archivo del .ctx.');
            }
            $fileOffset += 16;
            $nameEnd = strpos($binary, "\0", $fileOffset);
            if ($nameEnd === false) {
                throw new RuntimeException('Nombre de archivo sin terminador en el archivo .ctx.');
            }
            $rawName = substr($binary, $fileOffset, $nameEnd - $fileOffset);
            $fileOffset = $nameEnd + 1;

            $basename = strtolower(basename(str_replace('\\', '/', $rawName)));
            $allNames[] = $rawName;

            $files[] = [
                'name' => $rawName,
                'basename' => $basename,
                'size' => (int) $file['cbFile'],
                'folder_offset' => (int) $file['uoffFolderStart'],
                'folder_index' => (int) $file['iFolder'],
            ];
        }

        $targetScreens = null;
        $targetElements = null;

        foreach ($files as $file) {
            if ($file['basename'] === 'screens.xml' && $targetScreens === null) {
                $targetScreens = $file;
            } elseif ($file['basename'] === 'elements.xml' && $targetElements === null) {
                $targetElements = $file;
            }
        }

        if ($targetScreens === null || $targetElements === null) {
            throw new RuntimeException(
                'El archivo .ctx no contiene Screens.xml y Elements.xml. Exporta con Export Database, no con Export Data.'
            );
        }

        if ($targetScreens['size'] > self::MAX_XML_BYTES || $targetElements['size'] > self::MAX_XML_BYTES) {
            throw new RuntimeException('Los archivos XML dentro del .ctx superan el tamaño máximo permitido (16 MB).');
        }

        $neededFolders = [];
        $neededFolders[$targetScreens['folder_index']] = max(
            $neededFolders[$targetScreens['folder_index']] ?? 0,
            $targetScreens['folder_offset'] + $targetScreens['size']
        );
        $neededFolders[$targetElements['folder_index']] = max(
            $neededFolders[$targetElements['folder_index']] ?? 0,
            $targetElements['folder_offset'] + $targetElements['size']
        );

        $folderBuffers = [];
        foreach ($neededFolders as $folderIndex => $bytesNeeded) {
            if (! isset($folders[$folderIndex])) {
                throw new RuntimeException('Índice de carpeta inválido dentro del archivo .ctx.');
            }
            $folderBuffers[$folderIndex] = $this->decompressFolder(
                $binary,
                $folders[$folderIndex],
                $cbCFData,
                $bytesNeeded
            );
        }

        $screensXml = substr(
            $folderBuffers[$targetScreens['folder_index']],
            $targetScreens['folder_offset'],
            $targetScreens['size']
        );
        $elementsXml = substr(
            $folderBuffers[$targetElements['folder_index']],
            $targetElements['folder_offset'],
            $targetElements['size']
        );

        if (strlen($screensXml) !== $targetScreens['size'] || strlen($elementsXml) !== $targetElements['size']) {
            throw new RuntimeException('No se pudieron extraer completamente Screens.xml y Elements.xml del archivo .ctx.');
        }

        return [
            'screens_xml' => $screensXml,
            'elements_xml' => $elementsXml,
            'files' => $allNames,
        ];
    }

    /**
     * @param  array{offset: int, blocks: int, compress: int}  $folder
     */
    private function decompressFolder(string $binary, array $folder, int $cbCFData, int $bytesNeeded): string
    {
        $compress = $folder['compress'];
        if ($compress !== self::COMPRESS_NONE && $compress !== self::COMPRESS_MSZIP) {
            throw new RuntimeException('El método de compresión del archivo .ctx no es compatible (solo MSZIP o sin compresión).');
        }

        if ($compress === self::COMPRESS_MSZIP && ! function_exists('inflate_init')) {
            throw new RuntimeException('El servidor PHP no tiene habilitada la extensión zlib necesaria para leer archivos .ctx.');
        }

        $maxToRead = min(max($bytesNeeded, 0), self::MAX_FOLDER_BYTES);
        $totalLength = strlen($binary);
        $offset = $folder['offset'];
        $blockCount = $folder['blocks'];

        if ($blockCount <= 0 || $blockCount > self::MAX_DATA_BLOCKS) {
            throw new RuntimeException('Cantidad de bloques comprimidos inválida en el archivo .ctx.');
        }

        $output = '';
        $dictionary = '';

        for ($i = 0; $i < $blockCount; $i++) {
            if ($offset + 8 > $totalLength) {
                throw new RuntimeException('Bloque comprimido truncado en el archivo .ctx.');
            }

            $dataHeader = unpack('Vcsum/vcbData/vcbUncomp', substr($binary, $offset, 8));
            if (! is_array($dataHeader)) {
                throw new RuntimeException('No se pudo leer la cabecera de un bloque en el archivo .ctx.');
            }

            $cbData = (int) $dataHeader['cbData'];
            $cbUncomp = (int) $dataHeader['cbUncomp'];
            $offset += 8 + $cbCFData;

            if ($offset + $cbData > $totalLength) {
                throw new RuntimeException('Datos comprimidos truncados en el archivo .ctx.');
            }

            $payload = substr($binary, $offset, $cbData);
            $offset += $cbData;

            if ($compress === self::COMPRESS_NONE) {
                $chunk = $payload;
            } else {
                if (strlen($payload) < 2 || substr($payload, 0, 2) !== 'CK') {
                    throw new RuntimeException('Bloque MSZIP inválido en el archivo .ctx (firma "CK" ausente).');
                }

                $rawDeflate = substr($payload, 2);
                $options = $dictionary !== '' ? ['dictionary' => $dictionary] : [];
                $context = @inflate_init(ZLIB_ENCODING_RAW, $options);

                if ($context === false) {
                    throw new RuntimeException('No se pudo inicializar el descompresor MSZIP.');
                }

                $chunk = @inflate_add($context, $rawDeflate, ZLIB_FINISH);

                if ($chunk === false) {
                    throw new RuntimeException('Error al descomprimir un bloque MSZIP del archivo .ctx.');
                }

                // Keep the last 32 KB as the sliding dictionary for the next MSZIP block.
                $combined = $dictionary.$chunk;
                $dictionary = strlen($combined) > 32768 ? substr($combined, -32768) : $combined;
            }

            if ($cbUncomp > 0 && strlen($chunk) !== $cbUncomp) {
                throw new RuntimeException('El tamaño descomprimido de un bloque MSZIP no coincide con su cabecera.');
            }

            if (strlen($output) + strlen($chunk) > self::MAX_FOLDER_BYTES) {
                throw new RuntimeException('El contenido descomprimido del archivo .ctx supera el límite de seguridad (32 MB).');
            }

            $output .= $chunk;

            if (strlen($output) >= $maxToRead) {
                break;
            }
        }

        return $output;
    }

    private function skipNullTerminatedString(string $binary, int $offset): int
    {
        $end = strpos($binary, "\0", $offset);
        if ($end === false) {
            throw new RuntimeException('Cadena sin terminador en la cabecera del archivo .ctx.');
        }

        return $end + 1;
    }
}
