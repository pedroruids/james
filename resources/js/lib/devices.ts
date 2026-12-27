export type CourseFormat = 'gpx' | 'fit';

export type SendMethod = {
    key: string;
    title: string;
    format: CourseFormat;
    /** Mostra "Copiar link" em vez de só o ficheiro (precisa de um link público). */
    byLink?: boolean;
    steps: string[];
    help?: { label: string; url: string };
    /** O que acontece aos sítios da rota neste caminho. */
    places: string;
};

export type Device = {
    key: string;
    name: string;
    methods: SendMethod[];
};

const UNSURE =
    'Os sítios vão dentro do ficheiro, mas não confirmámos se a app os mostra.';

/** Como pôr um percurso em cada marca, segundo as páginas de ajuda de cada uma. */
export const devices: Device[] = [
    {
        key: 'garmin',
        name: 'Garmin',
        methods: [
            {
                key: 'phone',
                title: 'Pelo telemóvel',
                format: 'gpx',
                steps: [
                    'Abre o ficheiro com a app Garmin Connect.',
                    'Escolhe o tipo de percurso e guarda.',
                    'No percurso, escolhe "Enviar para o dispositivo" e sincroniza.',
                ],
                help: {
                    label: 'Ajuda da Garmin',
                    url: 'https://support.garmin.com/en-US/?faq=wKuZXCaZRP4mWPX5aRz5h5',
                },
                places: 'O Garmin Connect pode perder os sítios ou avisar no local errado. Para os levares, usa o cabo.',
            },
            {
                key: 'cable',
                title: 'Por cabo',
                format: 'fit',
                steps: [
                    'Liga o Garmin ao computador.',
                    'Copia o ficheiro para a pasta GARMIN/NewFiles do aparelho.',
                    'Desliga o cabo: o percurso aparece em Percursos.',
                ],
                places: 'Os sítios vão como avisos ao longo do percurso.',
            },
        ],
    },
    {
        key: 'wahoo',
        name: 'Wahoo',
        methods: [
            {
                key: 'phone',
                title: 'Pelo telemóvel',
                format: 'gpx',
                steps: [
                    'Abre o ficheiro com a app Wahoo e aceita importar.',
                    'Vai a Explore, My Collection, My Routes e escolhe a rota.',
                    'Carrega em "Send to ELEMNT".',
                ],
                help: {
                    label: 'Ajuda da Wahoo',
                    url: 'https://support.wahoofitness.com/hc/en-us/articles/25936827245970',
                },
                places: 'Os sítios vão com a rota. No ACE, BOLT 3 e ROAM 3 aparecem no mapa; nos anteriores, só na lista de indicações.',
            },
        ],
    },
    {
        key: 'karoo',
        name: 'Karoo',
        methods: [
            {
                key: 'dashboard',
                title: 'Pelo site da Hammerhead',
                format: 'gpx',
                byLink: true,
                steps: [
                    'Entra em dashboard.hammerhead.io.',
                    'Carrega em Add e depois em Import. Cola o link ou escolhe o ficheiro.',
                    'No Karoo, abre Rotas e sincroniza.',
                ],
                help: {
                    label: 'Ajuda da Hammerhead',
                    url: 'https://support.hammerhead.io/hc/en-us/articles/360009626893',
                },
                places: 'O site da Hammerhead ignora os sítios do ficheiro. Lá, podes marcá-los à mão com o pino.',
            },
        ],
    },
    {
        key: 'suunto',
        name: 'Suunto',
        methods: [
            {
                key: 'phone',
                title: 'Pelo telemóvel',
                format: 'gpx',
                steps: [
                    'Descarrega o ficheiro para o telemóvel.',
                    'Na app Suunto, abre o mapa, carrega em + e importa a rota.',
                    'Guarda-a e sincroniza o relógio.',
                ],
                help: {
                    label: 'Ajuda da Suunto',
                    url: 'https://us.suunto.com/pages/how-do-i-import-a-gpx-file-in-suunto-app-for-android',
                },
                places: UNSURE,
            },
        ],
    },
    {
        key: 'coros',
        name: 'COROS',
        methods: [
            {
                key: 'phone',
                title: 'Pelo telemóvel',
                format: 'gpx',
                steps: [
                    'Abre o ficheiro com a app COROS e carrega em Save.',
                    'Em Explore, abre a biblioteca de rotas e escolhe-a.',
                    'Carrega em "Sync with Your Device" e depois em Send.',
                ],
                help: {
                    label: 'Ajuda da COROS',
                    url: 'https://support.coros.com/hc/en-us/articles/24181489692436',
                },
                places: UNSURE,
            },
        ],
    },
    {
        key: 'other',
        name: 'Outro',
        methods: [
            {
                key: 'gpx',
                title: 'GPX',
                format: 'gpx',
                steps: [
                    'Abre o ficheiro com a app do teu aparelho e importa-o como rota ou percurso.',
                ],
                places: UNSURE,
            },
            {
                key: 'fit',
                title: 'FIT',
                format: 'fit',
                steps: [
                    'Copia o ficheiro para o aparelho, ou importa-o na app como percurso.',
                ],
                places: UNSURE,
            },
        ],
    },
];
