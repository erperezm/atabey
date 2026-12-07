<?php

namespace App\Install;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A failure of the web installer that is safe to show to the person installing.
 *
 * The message is a translation key (lang/{locale}/installer.php); nothing here may contain
 * passwords or file contents.
 */
class InstallerException extends RuntimeException
{
    /**
     * @param  array<string, string|int>  $replace  Values for the translation placeholders
     */
    public function __construct(
        public readonly string $key,
        public readonly int $status = 422,
        public readonly array $replace = [],
    ) {
        parent::__construct($key);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'code' => $this->key,
            'message' => __('installer.'.$this->key, $this->replace),
        ], $this->status);
    }
}
