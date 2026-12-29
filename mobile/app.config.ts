import type { ExpoConfig } from 'expo/config';

const location =
    'O james usa a tua localização para te mostrar no mapa, dizer o que há à tua volta e gravar o teu percurso.';

const config: ExpoConfig = {
    name: 'james',
    slug: 'james',
    version: '0.2.1',
    scheme: 'james',
    orientation: 'portrait',
    userInterfaceStyle: 'light',
    icon: './assets/icon.png',
    backgroundColor: '#F5F7F2',
    ios: {
        bundleIdentifier: 'dev.setuptech.james',
        // O TestFlight recusa números repetidos: o workflow manda o da execução.
        buildNumber: process.env.IOS_BUILD_NUMBER ?? '1',
        supportsTablet: false,
        // Sem "audio", o iPhone cala as indicações do co-piloto com o ecrã bloqueado.
        infoPlist: { UIBackgroundModes: ['audio'] },
        config: { usesNonExemptEncryption: false },
    },
    android: {
        package: 'dev.setuptech.james',
        // Sobe em cada APK: o Android recusa instalar por cima com um número menor.
        versionCode: 3,
        adaptiveIcon: {
            foregroundImage: './assets/icon-foreground.png',
            backgroundColor: '#1E4634',
        },
    },
    web: { output: 'single', favicon: './assets/favicon.png' },
    plugins: [
        'expo-router',
        'expo-font',
        ['expo-secure-store', { faceIDPermission: false }],
        'expo-sqlite',
        ['expo-splash-screen', { image: './assets/splash.png', imageWidth: 160, backgroundColor: '#F5F7F2' }],
        [
            'expo-location',
            {
                locationWhenInUsePermission: location,
                locationAlwaysAndWhenInUsePermission:
                    'Com o ecrã desligado, o james só usa a localização enquanto estás a gravar um percurso.',
                motionUsagePermission: false,
                isIosBackgroundLocationEnabled: true,
                isAndroidForegroundServiceEnabled: true,
                // Com o serviço em primeiro plano (a notificação da gravação) não é
                // preciso pedir "Permitir sempre" no Android.
                isAndroidBackgroundLocationEnabled: false,
            },
        ],
        'expo-document-picker',
        'expo-sharing',
        [
            'expo-image-picker',
            {
                cameraPermission: 'O james usa a câmara para juntares fotos ao feed das tuas rotas.',
                photosPermission: 'O james abre as tuas fotografias para juntares uma ao feed das tuas rotas.',
                microphonePermission: false,
            },
        ],
        '@maplibre/maplibre-react-native',
    ],
    experiments: { typedRoutes: true, reactCompiler: true },
};

export default config;
