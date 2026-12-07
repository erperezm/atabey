<?php

namespace App\Http\Controllers;

use App\Logs\ErrorLogReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The latest application errors, for the platform administrator (ATB-0.14). */
class ErrorLogController extends Controller
{
    public function __invoke(Request $request, ErrorLogReader $reader): JsonResponse
    {
        $limit = min(100, max(1, (int) $request->query('limit', 50)));

        return response()->json(['data' => $reader->latest($limit)]);
    }
}
