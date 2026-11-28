<?php

namespace App\Modules\Quizzes\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Exceptions\QuizChanged;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Support\Facades\DB;

/**
 * Creates a draft or saves changes to one (PRD §5). Drafts may be incomplete: only
 * length limits apply (validated by the request), and publish validation comes later.
 *
 * Questions are saved in the order given (authoring order, PRD §4). Existing questions
 * keep their ids; removed ones are deleted; ids from other quizzes are ignored.
 */
final class SaveDraft
{
    /**
     * @param  array{
     *     title: string,
     *     description?: string|null,
     *     mode?: string|null,
     *     seconds_per_question?: int|null,
     *     questions?: array<int, array{id?: int|null, prompt?: string|null, options: array<int, string|null>, correct_option_index?: int|null}>
     * }  $data
     */
    public function handle(User $creator, array $data, ?Quiz $quiz = null): Quiz
    {
        return DB::transaction(function () use ($creator, $data, $quiz) {
            if ($quiz !== null) {
                // Lock and re-read: a publish in another tab must not slip in between
                // the status check and the question changes (PRD §5 immutability).
                $quiz = Quiz::query()->lockForUpdate()->findOrFail($quiz->id);

                if (! $quiz->isDraft() || ! $quiz->isCreatedBy($creator)) {
                    throw new QuizChanged('This quiz was published in another tab, so it can no longer be edited.');
                }
            }

            $quiz ??= new Quiz;
            $quiz->fill([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'mode' => $data['mode'] ?? null,
                'seconds_per_question' => $data['seconds_per_question'] ?? null,
            ]);
            $quiz->user_id ??= $creator->id;
            $quiz->save();

            $this->syncQuestions($quiz, $data['questions'] ?? []);

            // Bump the draft's updated_at even when only questions changed.
            $quiz->touch();

            return $quiz;
        });
    }

    /**
     * @param  array<int, array{id?: int|null, prompt?: string|null, options: array<int, string|null>, correct_option_index?: int|null}>  $questions
     */
    private function syncQuestions(Quiz $quiz, array $questions): void
    {
        $existing = $quiz->questions()->get()->keyBy('id');
        $kept = [];

        foreach (array_values($questions) as $position => $input) {
            $attributes = [
                'position' => $position,
                'prompt' => (string) ($input['prompt'] ?? ''),
                'options' => array_map(fn ($option) => (string) ($option ?? ''), array_values($input['options'])),
                'correct_option_index' => $input['correct_option_index'] ?? null,
            ];

            $question = isset($input['id']) ? $existing->get($input['id']) : null;

            if ($question !== null) {
                $question->update($attributes);
                $kept[] = $question->id;
            } else {
                $kept[] = $quiz->questions()->create($attributes)->id;
            }
        }

        // Delete model by model (not one bulk query) so `deleting` / `deleted` events fire:
        // other modules react to question changes (e.g. Gameplay removes a draft's test
        // runs, Q5).
        $quiz->questions()->whereNotIn('id', $kept)->get()->each->delete();
    }
}
