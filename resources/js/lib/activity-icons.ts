/**
 * Um ícone e uma cor por tipo de atividade (`App\Enums\ActivityType`), iguais
 * no mapa e na lista. Traços numa grelha de 24 x 24, como os ícones do Lucide.
 */
export type ActivityIcon = {
    paths: string[];
    color: string;
    /** Cor dos traços em cima de `color`. */
    ink: string;
};

const LIGHT = '#ffffff';
const DARK = '#17211b';

const WHEELS = [
    'M22 17.5a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0Z',
    'M9 17.5a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0Z',
];

const OTHER: ActivityIcon = {
    // Percurso entre dois pontos.
    paths: [
        'M9 19a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
        'M9 19h8.5a3.5 3.5 0 0 0 0-7h-11a3.5 3.5 0 0 1 0-7H15',
        'M21 5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
    ],
    color: '#4e5a53',
    ink: LIGHT,
};

const ICONS: Record<string, ActivityIcon> = {
    // Montanha.
    hiking: {
        paths: ['m8 3 4 8 5-5 5 15H2L8 3z'],
        color: '#1e4634',
        ink: LIGHT,
    },
    // Pegadas.
    walking: {
        paths: [
            'M4 16v-2.38C4 11.5 2.97 10.5 3 8c.03-2.72 1.49-6 4.5-6C9.37 2 10 3.8 10 5.5c0 3.11-2 5.66-2 8.68V16a2 2 0 1 1-4 0Z',
            'M20 20v-2.38c0-2.12 1.03-3.12 1-5.62-.03-2.72-1.49-6-4.5-6C14.63 6 14 7.8 14 9.5c0 3.11 2 5.66 2 8.68V20a2 2 0 1 0 4 0Z',
            'M16 17h4',
            'M4 13h4',
        ],
        color: '#1f8a8a',
        ink: LIGHT,
    },
    // Vieira.
    pilgrimage: {
        paths: [
            'M9 21h6l1.5-3C20 15 21.5 12.5 21.5 10a9.5 7.5 0 0 0-19 0c0 2.5 1.5 5 5 8Z',
            'M12 18V2.5',
            'M9.5 18 6.5 4.5',
            'M14.5 18l3-13.5',
        ],
        color: '#f2b705',
        ink: DARK,
    },
    // Pessoa a correr.
    running: {
        paths: [
            'M17.5 4a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0Z',
            'M6 11.5 9 8h5l2.5 3.5H20',
            'M13.5 8 11 14l4 2.5V22',
            'm11 14-2 4H4',
        ],
        color: '#a8325a',
        ink: LIGHT,
    },
    // Bicicleta.
    mtb: {
        paths: [
            ...WHEELS,
            'M5.5 17.5 9 9h7l2.5 8.5',
            'M9 9l3.5 8.5L16 9l-.5-3H18',
            'M7 6h4',
        ],
        color: '#b4501c',
        ink: LIGHT,
    },
    // Bicicleta em piso de gravilha.
    gravel: {
        paths: [
            'M22 13.5a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0Z',
            'M9 13.5a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0Z',
            'M5.5 13.5 9 5h7l2.5 8.5',
            'M9 5l3.5 8.5L16 5l-.5-3H18',
            'M4 21h.01M9.3 21h.01M14.6 21h.01M20 21h.01',
        ],
        color: '#7d6238',
        ink: LIGHT,
    },
    // Ciclista.
    road: {
        paths: [
            ...WHEELS,
            'M16 5a1 1 0 1 1-2 0 1 1 0 0 1 2 0Z',
            'M12 17.5V14l-3-3 4-3 2 3h2',
        ],
        color: '#2f6db5',
        ink: LIGHT,
    },
    other: OTHER,
};

export const ACTIVITY_TYPES = Object.keys(ICONS);

export function activityIcon(type: string): ActivityIcon {
    return ICONS[type] ?? OTHER;
}
