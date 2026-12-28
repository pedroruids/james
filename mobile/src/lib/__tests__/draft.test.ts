import { EMPTY_DRAFT, isEmpty, splitText } from '../draft';

describe('splitText', () => {
    it('faz de uma frase curta o título', () => {
        expect(splitText(' Cheguei a Barcelos ', 'Dia 1')).toEqual({ title: 'Cheguei a Barcelos', body: null });
    });

    it('separa a primeira frase do resto', () => {
        const rest = 'Muita chuva até à ponte de Barcelos e depois sol, com duas paragens para comer pelo caminho.';
        expect(splitText(`Dia duro. ${rest}`, 'Dia 1')).toEqual({ title: 'Dia duro', body: rest });
        expect(splitText('Dia duro\nMuita chuva', 'Dia 1')).toEqual({ title: 'Dia duro', body: 'Muita chuva' });
    });

    it('usa o título de recurso sem texto ou com uma frase enorme', () => {
        const long = 'palavra '.repeat(30).trim();
        expect(splitText('', 'Dia 1')).toEqual({ title: 'Dia 1', body: null });
        expect(splitText(long, 'Dia 1')).toEqual({ title: 'Dia 1', body: long });
    });
});

it('sabe quando não há nada para publicar', () => {
    expect(isEmpty({ ...EMPTY_DRAFT, text: '  ' })).toBe(true);
    expect(isEmpty({ ...EMPTY_DRAFT, photoUri: 'file:///a.jpg' })).toBe(false);
});
