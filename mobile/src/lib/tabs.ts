import type { IconName } from '@/components/icon';

/**
 * A barra de baixo. Trocar a ordem ou um separador é só aqui: `name` é o ficheiro
 * em src/app/(tabs). "Começar" não é um separador, abre por cima.
 */
export const TABS: ({ name: string; label: string; icon: IconName } | 'record')[] = [
    { name: 'index', label: 'Início', icon: 'home' },
    { name: 'explorar', label: 'Explorar', icon: 'search' },
    'record',
    { name: 'caminhos', label: 'Caminhos', icon: 'arrow' },
    { name: 'meus', label: 'Os meus', icon: 'route' },
];
