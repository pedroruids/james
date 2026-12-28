<?php

namespace App\Enums;

/** Os dois grupos da página Caminhos e GR. */
enum CaminhoKind: string
{
    case Santiago = 'santiago';
    case GrandeRota = 'gr';

    /** Atividade com que aparece no mapa do Explorar. */
    public function activity(): ActivityType
    {
        return match ($this) {
            self::Santiago => ActivityType::Pilgrimage,
            self::GrandeRota => ActivityType::Hiking,
        };
    }
}
