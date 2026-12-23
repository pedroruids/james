/**
 * Leitor mínimo de ZIP para o browser. Lê só o índice e as entradas pedidas,
 * sem carregar o ficheiro inteiro para a memória (um arquivo do Strava com
 * fotografias pode ter vários GB).
 */
export type ZipEntry = {
    name: string;
    method: number;
    compressedSize: number;
    headerOffset: number;
};

const END_SIGNATURE = 0x06054b50;
const ZIP64_LOCATOR_SIGNATURE = 0x07064b50;
const ZIP64_END_SIGNATURE = 0x06064b50;
const ENTRY_SIGNATURE = 0x02014b50;
const LOCAL_SIGNATURE = 0x04034b50;
const MAX_UINT32 = 0xffffffff;

async function view(file: Blob, start: number, end: number): Promise<DataView> {
    return new DataView(await file.slice(start, end).arrayBuffer());
}

/** Posição e tamanho do índice, que está no fim do ficheiro. */
async function locateDirectory(
    file: Blob,
): Promise<{ offset: number; size: number }> {
    // 22 bytes fixos, um comentário até 64 KB e o localizador ZIP64 (20 bytes).
    const start = Math.max(0, file.size - 22 - 0xffff - 20);
    const tail = await view(file, start, file.size);

    let end = tail.byteLength - 22;
    while (end >= 0 && tail.getUint32(end, true) !== END_SIGNATURE) {
        end--;
    }

    if (end < 0) {
        throw new Error('O ficheiro não é um zip válido.');
    }

    if (
        end >= 20 &&
        tail.getUint32(end - 20, true) === ZIP64_LOCATOR_SIGNATURE
    ) {
        const at = Number(tail.getBigUint64(end - 12, true));
        const record = await view(file, at, at + 56);
        if (
            record.byteLength === 56 &&
            record.getUint32(0, true) === ZIP64_END_SIGNATURE
        ) {
            return {
                size: Number(record.getBigUint64(40, true)),
                offset: Number(record.getBigUint64(48, true)),
            };
        }
    }

    return {
        size: tail.getUint32(end + 12, true),
        offset: tail.getUint32(end + 16, true),
    };
}

export async function readZipEntries(file: Blob): Promise<ZipEntry[]> {
    const { offset, size } = await locateDirectory(file);
    const directory = await view(file, offset, offset + size);
    const decoder = new TextDecoder();
    const entries: ZipEntry[] = [];

    let at = 0;
    while (
        at + 46 <= directory.byteLength &&
        directory.getUint32(at, true) === ENTRY_SIGNATURE
    ) {
        const nameLength = directory.getUint16(at + 28, true);
        const extraLength = directory.getUint16(at + 30, true);
        const commentLength = directory.getUint16(at + 32, true);
        const size32 = directory.getUint32(at + 24, true);
        let compressedSize = directory.getUint32(at + 20, true);
        let headerOffset = directory.getUint32(at + 42, true);

        // ZIP64: os valores que não cabem em 32 bits vêm no campo extra, por ordem.
        let extra = at + 46 + nameLength;
        const extraEnd = extra + extraLength;
        while (extra + 4 <= extraEnd) {
            const length = directory.getUint16(extra + 2, true);
            if (directory.getUint16(extra, true) === 0x0001) {
                let value = extra + 4 + (size32 === MAX_UINT32 ? 8 : 0);
                if (compressedSize === MAX_UINT32) {
                    compressedSize = Number(
                        directory.getBigUint64(value, true),
                    );
                    value += 8;
                }
                if (headerOffset === MAX_UINT32) {
                    headerOffset = Number(directory.getBigUint64(value, true));
                }
            }
            extra += 4 + length;
        }

        entries.push({
            name: decoder.decode(
                new Uint8Array(directory.buffer, at + 46, nameLength),
            ),
            method: directory.getUint16(at + 10, true),
            compressedSize,
            headerOffset,
        });
        at += 46 + nameLength + extraLength + commentLength;
    }

    return entries;
}

export async function readZipEntry(file: Blob, entry: ZipEntry): Promise<Blob> {
    const header = await view(
        file,
        entry.headerOffset,
        entry.headerOffset + 30,
    );
    if (
        header.byteLength < 30 ||
        header.getUint32(0, true) !== LOCAL_SIGNATURE
    ) {
        throw new Error(`O zip está incompleto (${entry.name}).`);
    }

    const start =
        entry.headerOffset +
        30 +
        header.getUint16(26, true) +
        header.getUint16(28, true);
    const data = file.slice(start, start + entry.compressedSize);

    if (entry.method === 0) {
        return data;
    }
    if (entry.method !== 8) {
        throw new Error(`Compressão não suportada (${entry.name}).`);
    }

    return new Response(
        data.stream().pipeThrough(new DecompressionStream('deflate-raw')),
    ).blob();
}
