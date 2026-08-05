<?php

namespace App\Livewire\Concerns;

use App\Exceptions\DuplicateSubmissionException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Guards transactional forms (vouchers, etc.) against accidental double submission. A unique
 * token is generated when the form loads; the first submit inserts it, any duplicate submit
 * (double-click, network retry, back-button resubmit) fails the unique insert.
 *
 * Usage:
 *   - call $this->newSubmissionToken() in mount()
 *   - wrap the write in $this->withSubmissionGuard('context', fn () => ...service call...)
 */
trait PreventsDoubleSubmission
{
    public string $submissionToken = '';

    public function newSubmissionToken(): void
    {
        $this->submissionToken = (string) Str::uuid();
    }

    /**
     * Run $callback exactly once for this token. The token insert and the work share one
     * transaction, so if the work throws, the token is rolled back and a genuine retry is allowed.
     *
     * @throws DuplicateSubmissionException when this token was already consumed.
     */
    protected function withSubmissionGuard(string $context, callable $callback): mixed
    {
        if ($this->submissionToken === '') {
            $this->newSubmissionToken();
        }

        try {
            $result = DB::transaction(function () use ($context, $callback) {
                try {
                    DB::table('submission_tokens')->insert([
                        'token' => $this->submissionToken,
                        'context' => $context,
                        'user_id' => auth()->id(),
                        'created_at' => now(),
                    ]);
                } catch (QueryException $e) {
                    throw new DuplicateSubmissionException('This form was already submitted.');
                }

                return $callback();
            });
        } finally {
            // Whether it succeeded or failed, the next legitimate submission needs a fresh token.
            $this->newSubmissionToken();
        }

        return $result;
    }
}
