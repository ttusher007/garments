<?php

namespace App\Exceptions;

use RuntimeException;

/** Thrown when a form's submission token was already consumed (see PreventsDoubleSubmission). */
class DuplicateSubmissionException extends RuntimeException {}
