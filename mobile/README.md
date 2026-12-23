# james: app móvel

App para iOS e Android em React Native (Expo SDK 58), com MapLibre. Usa a API do james (`routes/api.php`).

## Correr

Precisa de uma versão de desenvolvimento da app (o Expo Go não traz o MapLibre), por isso de Android Studio ou de Xcode.

```bash
cd mobile
npm install
cp .env.example .env     # endereço da API e chave do MapTiler
npm run android          # ou: npm run ios
```

Depois de instalada uma vez, basta `npm start` e abrir a app no telemóvel.

- `EXPO_PUBLIC_API_URL`: servidor do james. Com o Laravel no computador, usar o IP da rede local e `php artisan serve --host=0.0.0.0`.
- `EXPO_PUBLIC_MAPTILER_KEY`: chave própria para a app. A do site está restrita a endereços web e não funciona aqui.

`npm run web` abre a app no browser, só para ver ecrãs durante o desenvolvimento (ficheiros `*.web.*`).

## Verificar

```bash
npm run typecheck
npm test
```

## Como está organizada

- `src/app`: ecrãs (Expo Router). A barra de baixo define-se em `src/lib/tabs.ts`.
- `src/lib/copilot.ts`: distância que falta, viragens, subidas e avisos. Só cálculo, com testes.
- `src/recording`: gravação. O GPS (`task.ts`, também com o ecrã desligado) chama `recorder.ts`, que guarda cada ponto em SQLite.
  Se a app for fechada, a gravação volta em pausa. `sync.ts` envia o GPX quando há rede, sem duplicar (`client_ref`).
- `src/lib/use-api.ts`: mostra a última resposta guardada enquanto pede a nova, e fica com ela se não houver rede.

## Limites conhecidos

- O trilho a seguir e os sítios à volta ficam no telemóvel; o fundo do mapa precisa de rede.
- As viragens saem da forma da linha, não dos cruzamentos: uma curva apertada também dá aviso.
- Por fazer: editor, passaporte, publicar e partilhar a partir da app, avisos push, Karoo e Garmin.
