<?php

namespace App\Service\Forms;

use App\Http\Resources\FormSubmissionResource;
use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use App\Models\Forms\FormSubmissionDeletion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;

/**
 * A form's submissions and submission deletions in the order they last changed, oldest first, read
 * page by page with an opaque cursor, so an API client can keep a copy of the submissions in sync.
 *
 * Positions are (time, kind, id): a submission's updated_at or a deletion's deleted_at, submissions
 * before deletions at the same time, then the id. Once a read reaches the end, the next cursor goes
 * back to LAG_SECONDS ago, so a change saved by a transaction that commits late is still returned;
 * the most recent changes may thus be returned again. A form that does not change still moves the
 * cursor on, so a client that reads it regularly never needs to start over.
 *
 * Every submission comes with its status, partial ones included: a filter on status would let a
 * submission whose status changed leave the stream without a word, and the client keep it.
 * A read without a cursor starts a copy from scratch: it lists every submission, and only the
 * deletions from LAG_SECONDS before it began (the cursor's "since"). Deletions are needed from the
 * later of the position and "since", so a cursor expires once those may have been forgotten.
 */
class SubmissionChanges
{
    public const LAG_SECONDS = 60;

    private const KIND_SUBMISSION = 0;
    private const KIND_DELETION = 1;

    public function page(Form $form, ?string $cursor, int $limit): array
    {
        $after = $cursor === null ? null : $this->decode($cursor);
        // Taken before reading, so a change saved during the queries still falls inside LAG_SECONDS
        $floor = CarbonImmutable::now()->subSeconds(self::LAG_SECONDS);
        $since = $after['s'] ?? $floor->startOfSecond();
        if ($after !== null && $after['t']->max($since)->lessThan($this->oldestKeptDeletion())) {
            throw new HttpResponseException(response()->json([
                'message' => 'This cursor is older than the deleted submissions this instance keeps. Read all the submissions again, without a cursor.',
                'code' => 'cursor_expired',
            ], 410));
        }

        $submissions = $this->after(
            // Rows without updated_at (written outside the app) cannot be placed, see the migration
            // that fills it in
            $form->submissions()->with('form.workspace')->whereNotNull('updated_at')->getQuery(),
            'updated_at',
            self::KIND_SUBMISSION,
            $after
        );
        $deletions = $this->after(
            FormSubmissionDeletion::query()
                ->where('form_id', $form->id)
                ->where('deleted_at', '>=', $since->format('Y-m-d H:i:s')),
            'deleted_at',
            self::KIND_DELETION,
            $after
        );
        $items = collect()
            ->concat($submissions->limit($limit + 1)->get()->map(fn (FormSubmission $submission) => [
                'position' => $this->position($submission->updated_at, self::KIND_SUBMISSION, $submission->id),
                'model' => $submission,
            ]))
            ->concat($deletions->limit($limit + 1)->get()->map(fn (FormSubmissionDeletion $deletion) => [
                'position' => $this->position($deletion->deleted_at, self::KIND_DELETION, $deletion->id),
                'model' => $deletion,
            ]))
            ->sort(fn ($a, $b) => $this->compare($a['position'], $b['position']))
            ->values();

        $hasMore = $items->count() > $limit;
        $items = $items->take($limit);

        // At the end, everything after the cursor has been read: go on from LAG_SECONDS ago, so a
        // change saved late, within LAG_SECONDS, is still listed next time
        $last = $hasMore
            ? $items->last()['position']
            : $this->position($floor, self::KIND_DELETION, PHP_INT_MAX);

        return [
            'data' => $items->map(fn ($item) => $this->present($item['model']))->all(),
            'next_cursor' => $this->encode($last, $since),
            'has_more' => $hasMore,
        ];
    }

    private function after(Builder $query, string $column, int $kind, ?array $after): Builder
    {
        if ($after !== null) {
            $time = $after['t']->format('Y-m-d H:i:s');
            $query->where(function (Builder $query) use ($column, $kind, $after, $time) {
                $query->where($column, '>', $time);
                if ($kind > $after['k']) {
                    $query->orWhere($column, '=', $time);
                } elseif ($kind === $after['k']) {
                    $query->orWhere(fn (Builder $query) => $query->where($column, '=', $time)->where('id', '>', $after['i']));
                }
            });
        }

        return $query->orderBy($column)->orderBy('id');
    }

    private function present(FormSubmission|FormSubmissionDeletion $model): array
    {
        if ($model instanceof FormSubmissionDeletion) {
            return [
                'type' => 'deleted',
                'id' => $model->submission_id,
                'form_id' => $model->form_id,
                'status' => $model->status,
                'deleted_at' => $model->deleted_at->toIso8601ZuluString(),
            ];
        }

        return array_merge(
            ['type' => 'submission', 'status' => $model->status],
            (new FormSubmissionResource($model))->resolve()
        );
    }

    private function oldestKeptDeletion(): CarbonImmutable
    {
        return CarbonImmutable::now()->subDays(max(1, (int) config('opnform.submission_deletions.retention_days')));
    }

    private function position($time, int $kind, int $id): array
    {
        return ['t' => CarbonImmutable::instance($time)->startOfSecond(), 'k' => $kind, 'i' => $id];
    }

    private function compare(array $a, array $b): int
    {
        return [$a['t']->getTimestamp(), $a['k'], $a['i']] <=> [$b['t']->getTimestamp(), $b['k'], $b['i']];
    }

    private function encode(array $position, CarbonImmutable $since): string
    {
        return rtrim(strtr(base64_encode(json_encode([
            't' => $position['t']->getTimestamp(),
            'k' => $position['k'],
            'i' => $position['i'],
            's' => $since->getTimestamp(),
        ])), '+/', '-_'), '=');
    }

    private function decode(string $cursor): array
    {
        $value = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true);
        if (
            !is_array($value)
            || !is_int($value['t'] ?? null)
            || !in_array($value['k'] ?? null, [self::KIND_SUBMISSION, self::KIND_DELETION], true)
            || !is_int($value['i'] ?? null)
            || !is_int($value['s'] ?? null)
        ) {
            throw ValidationException::withMessages(['cursor' => 'The cursor is not valid.']);
        }

        return [
            't' => CarbonImmutable::createFromTimestamp($value['t'], config('app.timezone')),
            'k' => $value['k'],
            'i' => $value['i'],
            's' => CarbonImmutable::createFromTimestamp($value['s'], config('app.timezone')),
        ];
    }
}
