<?php

namespace App\Courses;

use App\Enums\StopKind;

/**
 * Um sítio que vai com o percurso para o aparelho: onde dormir, comer, o que visitar.
 */
final readonly class CoursePlace
{
    public function __construct(
        public string $name,
        public float $lat,
        public float $lon,
        public ?StopKind $kind = null,
        public ?string $note = null,
        public ?int $poiId = null,
    ) {}

    /** Símbolo do waypoint no GPX (nomes da Garmin, os que as outras marcas também reconhecem). */
    public function symbol(): string
    {
        return match ($this->kind) {
            StopKind::Sleep => 'Lodging',
            StopKind::Eat => 'Restaurant',
            StopKind::Visit => 'Scenic Area',
            null => 'Flag, Blue',
        };
    }

    /**
     * Tipo do ponto no FIT (`course_point`). Só os que os aparelhos antigos já
     * conhecem: comida (4) ou genérico (0).
     */
    public function fitType(): int
    {
        return $this->kind === StopKind::Eat ? 4 : 0;
    }
}
