/** Carimbos (o "gosto" do james) de uma entrada, comentário, rota ou trilho. */
export type SealSummary = {
    count: number;
    /** Se quem está a ver já carimbou. */
    mine: boolean;
    /** Nomes dos últimos a carimbar (só nas páginas da rota e do trilho). */
    recent: string[];
};
