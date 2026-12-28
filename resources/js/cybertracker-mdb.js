import { Buffer } from 'buffer';

if (typeof globalThis.Buffer === 'undefined') {
    globalThis.Buffer = Buffer;
}

if (typeof window !== 'undefined' && typeof window.Buffer === 'undefined') {
    window.Buffer = Buffer;
}

if (typeof globalThis.global === 'undefined') {
    globalThis.global = globalThis;
}

if (typeof globalThis.process === 'undefined') {
    globalThis.process = {
        env: {},
        browser: true,
        version: '',
        versions: {},
        nextTick: (fn, ...args) => queueMicrotask(() => fn(...args)),
    };
}

let cachedMDBReader = null;

async function loadMDBReader() {
    if (cachedMDBReader) {
        return cachedMDBReader;
    }

    try {
        const mod = await import('mdb-reader/browser');
        const MDBReader = mod.default || mod.MDBReader || mod;

        if (typeof MDBReader !== 'function') {
            throw new Error('El módulo mdb-reader/browser no exportó un constructor válido.');
        }

        cachedMDBReader = MDBReader;

        return cachedMDBReader;
    } catch (err) {
        window.__cyberTrackerMdbError = err;
        console.error('[CyberTracker MDB] Error al cargar mdb-reader/browser:', err);
        throw new Error(`No se pudo cargar mdb-reader: ${err?.message || err}`);
    }
}

/**
 * Inflate raw deflate (no zlib header) bytes into a UTF-8 string.
 * Uses native DecompressionStream('deflate-raw') when available.
 *
 * @param {Uint8Array} bytes
 * @returns {Promise<string>}
 */
async function inflateRawToString(bytes) {
    if (typeof DecompressionStream !== 'undefined') {
        try {
            const stream = new Blob([bytes]).stream().pipeThrough(new DecompressionStream('deflate-raw'));
            const buffer = await new Response(stream).arrayBuffer();

            return decodeXmlBytes(new Uint8Array(buffer));
        } catch (err) {
            console.error('[CyberTracker MDB] Error al descomprimir ZipData:', err);
            throw new Error(`No se pudo descomprimir ZipData (deflate sin cabecera): ${err?.message || err}`);
        }
    }

    throw new Error('Tu navegador no soporta DecompressionStream ("deflate-raw"). Usa un navegador moderno o exporta el archivo como .ctx.');
}

/**
 * Decode XML bytes (UTF-8, UTF-16LE, UTF-16BE, or fallback).
 *
 * @param {Uint8Array} bytes
 * @returns {string}
 */
function decodeXmlBytes(bytes) {
    if (bytes.length >= 2 && bytes[0] === 0xff && bytes[1] === 0xfe) {
        return new TextDecoder('utf-16le').decode(bytes.subarray(2));
    }

    if (bytes.length >= 2 && bytes[0] === 0xfe && bytes[1] === 0xff) {
        return new TextDecoder('utf-16be').decode(bytes.subarray(2));
    }

    if (bytes.length >= 3 && bytes[0] === 0xef && bytes[1] === 0xbb && bytes[2] === 0xbf) {
        return new TextDecoder('utf-8').decode(bytes.subarray(3));
    }

    return new TextDecoder('utf-8', { fatal: false }).decode(bytes);
}

/**
 * Convert an MDB binary column value into a Uint8Array.
 *
 * @param {unknown} value
 * @returns {Uint8Array | null}
 */
function toUint8Array(value) {
    if (value == null) {
        return null;
    }

    if (value instanceof Uint8Array) {
        return value;
    }

    if (value instanceof ArrayBuffer) {
        return new Uint8Array(value);
    }

    if (Buffer.isBuffer(value)) {
        return new Uint8Array(value.buffer, value.byteOffset, value.byteLength);
    }

    return null;
}

/**
 * Read a CyberTracker Classic .mdb file in the browser.
 * Extracts only Screens and Elements XML from the Settings2 table.
 *
 * @param {File} file
 * @returns {Promise<{ screensXml: string, elementsXml: string, sourceName: string }>}
 */
export async function readCyberTrackerMdb(file) {
    if (!file) {
        throw new Error('Selecciona un archivo .mdb válido.');
    }

    const MDBReader = await loadMDBReader();
    const arrayBuffer = await file.arrayBuffer();
    const buffer = Buffer.from(arrayBuffer);

    let reader;
    try {
        reader = new MDBReader(buffer);
    } catch (err) {
        console.error('[CyberTracker MDB] Error al abrir archivo .mdb:', err);
        throw new Error(`No se pudo abrir la base de datos .mdb: ${err?.message || err}`);
    }

    const tableNames = reader.getTableNames();
    const settingsTableName = tableNames.find((name) => name.toLowerCase() === 'settings2');

    if (!settingsTableName) {
        throw new Error('El archivo .mdb no contiene la tabla Settings2 de CyberTracker Classic.');
    }

    const table = reader.getTable(settingsTableName);
    const columnNames = table.getColumnNames();

    const nameCol = columnNames.find((c) => c.toLowerCase() === 'name');
    const zipDataCol = columnNames.find((c) => c.toLowerCase() === 'zipdata');

    if (!nameCol || !zipDataCol) {
        throw new Error('La tabla Settings2 no contiene las columnas Name y ZipData.');
    }

    const rows = table.getData({ columns: [nameCol, zipDataCol] });

    let screensBytes = null;
    let elementsBytes = null;

    for (const row of rows) {
        const key = String(row[nameCol] ?? '').trim().toLowerCase();
        if (key === 'screens' || key === 'screens.xml') {
            screensBytes = toUint8Array(row[zipDataCol]);
        } else if (key === 'elements' || key === 'elements.xml') {
            elementsBytes = toUint8Array(row[zipDataCol]);
        }
    }

    if (!screensBytes || !elementsBytes) {
        throw new Error('La tabla Settings2 no contiene las entradas Screens y Elements requeridas.');
    }

    const [screensXml, elementsXml] = await Promise.all([
        inflateRawToString(screensBytes),
        inflateRawToString(elementsBytes),
    ]);

    return {
        screensXml,
        elementsXml,
        sourceName: file.name || 'cybertracker.mdb',
    };
}

function registerCyberTrackerMdbReader() {
    if (typeof window !== 'undefined') {
        window.readCyberTrackerMdb = readCyberTrackerMdb;
        window.__cyberTrackerMdbLoaded = true;
    }
}

registerCyberTrackerMdbReader();
document.addEventListener('livewire:navigated', registerCyberTrackerMdbReader);
