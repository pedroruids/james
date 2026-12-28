/** O que se escreve antes de publicar, com ou sem foto e sítio. */
export type Draft = {
    text: string;
    photoUri: string | null;
    place: { name: string; categoryId: number | null } | null;
};

export const EMPTY_DRAFT: Draft = { text: '', photoUri: null, place: null };

export function isEmpty(draft: Draft): boolean {
    return draft.text.trim() === '' && draft.photoUri === null && draft.place === null;
}

const MAX_TITLE = 90;

/**
 * Uma publicação tem título e texto, mas na app escreve-se tudo num campo só:
 * uma frase curta é o título; num texto maior, o título é a primeira frase.
 */
export function splitText(text: string, fallback: string): { title: string; body: string | null } {
    const clean = text.trim();
    if (clean === '') {
        return { title: fallback, body: null };
    }

    const line = clean.split('\n')[0].trim();
    if (line === clean && clean.length <= MAX_TITLE) {
        return { title: clean, body: null };
    }

    const sentence = /^.+?[.!?…](?=\s)/.exec(line)?.[0] ?? line;
    if (sentence.length > MAX_TITLE) {
        return { title: fallback, body: clean };
    }

    return { title: sentence.replace(/\.$/, ''), body: clean.slice(sentence.length).trim() || null };
}
