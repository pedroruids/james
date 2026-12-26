<?php

namespace App\Enums;

/** Para que se para num sítio, no plano de uma rota. */
enum StopKind: string
{
    case Sleep = 'sleep';
    case Eat = 'eat';
    case Visit = 'visit';
}
