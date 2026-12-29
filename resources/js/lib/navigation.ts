import { Compass, FolderHeart, Footprints, House } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { dashboard, explore, library } from '@/routes';
import { CAMINHOS_TITLE } from '@/lib/caminhos';
import { index as caminhosIndex } from '@/routes/caminhos';

export type Section = 'inicio' | 'explorar' | 'caminhos' | 'meus' | 'criar';

export type SectionLink = {
    key: Section;
    title: string;
    href: string;
    icon: LucideIcon;
};

/** As entradas do menu; "Criar" é um botão à parte. */
export const sections: SectionLink[] = [
    { key: 'inicio', title: 'Início', href: dashboard.url(), icon: House },
    { key: 'explorar', title: 'Explorar', href: explore.url(), icon: Compass },
    {
        key: 'caminhos',
        title: CAMINHOS_TITLE,
        href: caminhosIndex.url(),
        icon: Footprints,
    },
    {
        key: 'meus',
        title: 'Os meus',
        href: library.url(),
        icon: FolderHeart,
    },
];

const CREATING =
    /^\/(criar|tracks\/(create|editor|importar)|rotas\/criar|pois\/propor)/;
const MANAGING = /^\/(rotas\/[^/]+|tracks\/\d+)\/\w/;

/**
 * Em que entrada do menu fica uma página. A mesma rota está em "Os meus" para
 * quem a faz ou acompanha e em "Explorar" para os outros.
 */
export function sectionOf(
    url: string,
    props: Record<string, unknown>,
): Section | null {
    const path = url.split(/[?#]/)[0];

    if (/^\/(dashboard|feed)/.test(path)) {
        return 'inicio';
    }

    if (path.startsWith('/caminhos')) {
        return 'caminhos';
    }

    if (CREATING.test(path)) {
        return 'criar';
    }

    if (path.startsWith('/os-meus') || MANAGING.test(path) || isMine(props)) {
        return 'meus';
    }

    return /^\/(explorar|tracks|rotas|pois)/.test(path) ? 'explorar' : null;
}

function isMine(props: Record<string, unknown>): boolean {
    const header = props.header as { has_people?: boolean } | undefined;

    return props.canUpdate === true || header?.has_people === true;
}
