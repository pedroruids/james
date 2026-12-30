<?php

namespace App\Weather;

/**
 * O perigo de que se avisa.
 */
enum Kind: string
{
    case Thunder = 'thunder';
    case Rain = 'rain';
    case Wind = 'wind';
    case Snow = 'snow';
    case Heat = 'heat';
    case Cold = 'cold';
    case Fog = 'fog';
    case Dust = 'dust';
    case Avalanche = 'avalanche';
    case Fire = 'fire';

    public function label(): string
    {
        return match ($this) {
            self::Thunder => 'Trovoada',
            self::Rain => 'Chuva forte',
            self::Wind => 'Vento forte',
            self::Snow => 'Neve',
            self::Heat => 'Calor',
            self::Cold => 'Frio',
            self::Fog => 'Nevoeiro',
            self::Dust => 'Poeiras no ar',
            self::Avalanche => 'Avalanches',
            self::Fire => 'Risco de incêndio',
        };
    }

    /** O que fazer com isto no terreno, numa frase. */
    public function advice(): string
    {
        return match ($this) {
            self::Thunder => 'Evita cumes, cristas e árvores isoladas.',
            self::Rain => 'Cuidado com ribeiros cheios e piso escorregadio.',
            self::Wind => 'Cuidado nas zonas expostas e com ramos a cair.',
            self::Snow => 'O trilho pode ficar tapado e escorregadio.',
            self::Heat => 'Sai cedo e leva mais água.',
            self::Cold => 'Leva roupa quente e conta com gelo de manhã.',
            self::Fog => 'Vê-se mal as marcas: leva o percurso no aparelho.',
            self::Dust => 'Quem tem asma ou alergias deve poupar-se.',
            self::Avalanche => 'Não vás a encostas com neve sem informação local.',
            self::Fire => 'Pode haver caminhos florestais fechados. Confirma antes de ir e não faças lume.',
        };
    }

    /** Fenómenos do IPMA (`awarenessTypeName`). A agitação marítima fica de fora: vale para o distrito todo. */
    public static function fromIpma(string $name): ?self
    {
        return match ($name) {
            'Trovoada' => self::Thunder,
            'Precipitação' => self::Rain,
            'Vento' => self::Wind,
            'Neve' => self::Snow,
            'Tempo Quente' => self::Heat,
            'Tempo Frio' => self::Cold,
            'Nevoeiro' => self::Fog,
            default => null,
        };
    }

    /** Fenómenos da AEMET (`AEMET-Meteoalerta fenomeno`). */
    public static function fromAemet(string $code): ?self
    {
        return match ($code) {
            'TO' => self::Thunder,
            'PR' => self::Rain,
            'VI' => self::Wind,
            'NE' => self::Snow,
            'AT' => self::Heat,
            'BT' => self::Cold,
            'NI' => self::Fog,
            'VS' => self::Dust,
            'AL' => self::Avalanche,
            default => null,
        };
    }
}
