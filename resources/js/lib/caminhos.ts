import type { CaminhoKind } from '@/types';

/** Nome da página que junta os Caminhos de Santiago e as Grandes Rotas. */
export const CAMINHOS_TITLE = 'Caminhos e GR';

/** Como se chama no texto: "no Caminho", "no percurso". */
export function caminhoNoun(caminho: { kind: CaminhoKind }): string {
    return caminho.kind === 'gr' ? 'percurso' : 'Caminho';
}

/** Nome do botão e da página que criam a rota da pessoa. */
export function doCaminho(caminho: { kind: CaminhoKind }): string {
    return caminho.kind === 'gr' ? 'Fazer esta rota' : 'Fazer este Caminho';
}
