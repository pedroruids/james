import type { IconName } from '@/components/icon';

/**
 * A barra de baixo. Trocar a ordem ou um separador é só aqui: `name` é o ficheiro
 * em src/app/(tabs). "Gravar" não é um separador, abre por cima.
 */
export const TABS: ({ name: string; label: string; icon: IconName } | 'record')[] = [
    { name: 'index', label: 'Mapa', icon: 'map' },
    { name: 'explorar', label: 'Explorar', icon: 'search' },
    'record',
    { name: 'feed', label: 'Feed', icon: 'feed' },
    { name: 'eu', label: 'Eu', icon: 'me' },
];
