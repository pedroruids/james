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

## iPhone sem Mac

O workflow `ios` (`.github/workflows/ios.yml`) compila a app num Mac do GitHub, abre-a no simulador e deixa nos ficheiros da execução
um `.ipa` por assinar (`james-iphoneos`). Quem o instala assina-o com a sua conta Apple; com uma conta gratuita, deixa de abrir ao fim de 7 dias.

Para o TestFlight, corre-se à mão o workflow `testflight`. Precisa da app criada no App Store Connect (`dev.setuptech.james`) e destes segredos
do repositório: `APPLE_TEAM_ID`, `ASC_KEY_ID`, `ASC_ISSUER_ID` e `ASC_KEY_P8` (o texto do ficheiro `.p8` de uma chave com o papel Admin,
que a Apple exige para assinar sem certificados guardados aqui).

## Verificar

```bash
npm run typecheck
npm test
```

## Como está organizada

- `src/app`: ecrãs (Expo Router). A barra de baixo define-se em `src/lib/tabs.ts`: Início (com o feed), Explorar, Começar, Caminhos e Os meus.
- Só Avisos, Conta e as publicações pedem sessão. Quem grava sem conta fica com a gravação no telemóvel (`userId` = `GUEST`) até entrar.
- `comecar` abre as escolhas do botão do meio; `preparar` é o ecrã antes de sair; `copiloto` a gravação; `resumo/[id]` a chegada;
  `juntar` carrega um ficheiro e liga-o a um dia de uma rota.
- `src/lib/route-day.ts`: em que dia da rota se vai. Segue as regras de `App\Itineraries\RouteToday` no servidor.
- `src/lib/copilot.ts`: distância que falta, viragens, subidas e avisos. Só cálculo, com testes.
- `src/recording`: gravação. O GPS (`task.ts`, também com o ecrã desligado) chama `recorder.ts`, que guarda cada ponto em SQLite.
  Se a app for fechada, a gravação volta em pausa. `sync.ts` envia o GPX quando há rede, sem duplicar (`client_ref`), e depois o que está em
  `outbox.ts`: publicações, fotos e inícios por enviar.
- `src/lib/use-api.ts`: mostra a última resposta guardada enquanto pede a nova, e fica com ela se não houver rede.

- `src/components/weather.tsx`: previsão, avisos e vento de cada dia, em Início, na rota e no trilho. Os textos e ícones (`src/lib/weather.ts`)
  são os do site; mudar um obriga a rever o outro.

## Limites conhecidos

- O trilho a seguir e os sítios à volta ficam no telemóvel; o fundo do mapa precisa de rede.
- As viragens saem da forma da linha, não dos cruzamentos: uma curva apertada também dá aviso.
- Abrem no site: desenhar, juntar trilhos numa rota nova, fazer um Caminho ou uma GR e ajustar etapas.
- Por fazer: passaporte, receber um GPX partilhado por outra app, avisos push, envio direto para o Karoo.
