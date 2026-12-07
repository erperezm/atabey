<?php

namespace App\Http\Controllers;

use App\Backup\ProjectDump;
use App\Models\Project;
use App\Projects\ProjectRole;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Downloads the project's data as a SQL script, for the project's admins (ATB-0.16). */
class ProjectBackupController extends Controller
{
    public function __invoke(Request $request, Project $project, ProjectDump $dump): StreamedResponse
    {
        abort_unless($project->roleOf($request->user()) === ProjectRole::Admin, 403);

        $filename = sprintf('atabey-%s-%s.sql', Str::slug($project->name) ?: 'project', now()->format('Ymd-His'));

        return response()->streamDownload(
            fn () => $dump->write($project, function (string $chunk): void {
                echo $chunk;
                flush();
            }),
            $filename,
            ['Content-Type' => 'application/sql; charset=UTF-8'],
        );
    }
}
