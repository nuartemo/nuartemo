<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Regras de uso (globais ou por chave): dias da semana, faixas de horário para
 * o início da retirada, duração máxima e pessoas autorizadas. Horários são
 * avaliados no fuso civil de America/Fortaleza.
 */
final class AccessRules
{
    /**
     * @param  list<int>  $weekdays  0 = domingo
     * @param  list<array{start: string, end: string}>  $windows
     * @param  list<int>  $allowedMemberIds
     */
    public function __construct(
        public readonly array $weekdays = [0, 1, 2, 3, 4, 5, 6],
        public readonly array $windows = [],
        public readonly ?int $maxDurationMinutes = null,
        public readonly array $allowedMemberIds = [],
    ) {}

    /**
     * @param  array<string, mixed>  $value
     */
    public static function fromArray(array $value): self
    {
        return new self(
            weekdays: array_values(array_map('intval', $value['weekdays'] ?? [0, 1, 2, 3, 4, 5, 6])),
            windows: array_values(array_map(
                fn (array $window): array => ['start' => (string) $window['start'], 'end' => (string) $window['end']],
                $value['windows'] ?? [],
            )),
            maxDurationMinutes: isset($value['maxDurationMinutes']) ? (int) $value['maxDurationMinutes'] : null,
            allowedMemberIds: array_values(array_map('intval', $value['allowedMemberIds'] ?? [])),
        );
    }

    /**
     * @return array{weekdays: list<int>, windows: list<array{start: string, end: string}>, maxDurationMinutes: int|null, allowedMemberIds: list<int>}
     */
    public function toArray(): array
    {
        return [
            'weekdays' => $this->weekdays,
            'windows' => $this->windows,
            'maxDurationMinutes' => $this->maxDurationMinutes,
            'allowedMemberIds' => $this->allowedMemberIds,
        ];
    }

    /**
     * Regras de validação para um campo de regras recebido pela API.
     *
     * @return array<string, list<mixed>>
     */
    public static function validationRules(string $prefix): array
    {
        return [
            $prefix => ['required', 'array'],
            "{$prefix}.weekdays" => ['required', 'array', 'min:1'],
            "{$prefix}.weekdays.*" => ['integer', 'between:0,6', 'distinct'],
            "{$prefix}.windows" => ['present', 'array', 'max:10'],
            "{$prefix}.windows.*.start" => ['required', 'date_format:H:i'],
            "{$prefix}.windows.*.end" => ['required', 'date_format:H:i', "after:{$prefix}.windows.*.start"],
            "{$prefix}.maxDurationMinutes" => ['nullable', 'integer', 'min:1', 'max:10080'],
            "{$prefix}.allowedMemberIds" => ['present', 'array'],
            "{$prefix}.allowedMemberIds.*" => ['integer', 'distinct', 'exists:users,id'],
        ];
    }

    /**
     * Confere se a pessoa pode usar a chave no período informado.
     *
     * @throws ValidationException
     */
    public function enforce(CarbonImmutable $startsAt, CarbonImmutable $endsAt, int $userId): void
    {
        $start = $startsAt->setTimezone(LocalTime::ZONE);
        $end = $endsAt->setTimezone(LocalTime::ZONE);

        if ($this->allowedMemberIds !== [] && ! in_array($userId, $this->allowedMemberIds, true)) {
            $this->fail('Esta chave não está liberada para esta pessoa.');
        }

        if ($this->maxDurationMinutes !== null && $start->diffInMinutes($end) > $this->maxDurationMinutes) {
            $this->fail("A duração máxima permitida é de {$this->maxDurationMinutes} minutos.");
        }

        for ($day = $start->startOfDay(), $limit = 0; $day < $end && $limit < 8; $day = $day->addDay(), $limit++) {
            if (! in_array($day->dayOfWeek, $this->weekdays, true)) {
                $this->fail('O período inclui um dia não autorizado.');
            }
        }

        $time = $start->format('H:i');
        if ($this->windows !== [] && ! collect($this->windows)->contains(
            fn (array $window): bool => $window['start'] <= $time && $time <= $window['end'],
        )) {
            $this->fail('O início da retirada está fora dos horários autorizados.');
        }
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['starts_at' => $message]);
    }
}
