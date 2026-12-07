<?php

namespace App\Http\Controllers\Install;

use App\Http\Controllers\Controller;
use App\Http\Requests\Install\DatabaseRequest;
use App\Http\Requests\Install\InstallRequest;
use App\Install\Installer;
use App\Scheduling\SchedulerHeartbeat;
use Illuminate\Http\JsonResponse;

/**
 * HTTP layer of the web installer. All the logic is in {@see Installer}.
 */
class InstallController extends Controller
{
    public function __construct(private readonly Installer $installer) {}

    public function status(): JsonResponse
    {
        return response()->json($this->installer->status());
    }

    public function requirements(): JsonResponse
    {
        return response()->json($this->installer->requirements());
    }

    public function testDatabase(DatabaseRequest $request): JsonResponse
    {
        return response()->json($this->installer->testDatabase($request->databaseSettings()));
    }

    public function install(InstallRequest $request): JsonResponse
    {
        $result = $this->installer->install(
            $request->databaseSettings(),
            $request->adminData(),
            rtrim($request->validated('app_url'), '/'),
            $request->validated('locale'),
        );

        return response()->json($result, 201);
    }

    /** Whether the cron job runs, and the line to create it. Asked after installing. */
    public function scheduler(SchedulerHeartbeat $heartbeat): JsonResponse
    {
        return response()->json($heartbeat->status());
    }

    public function update(): JsonResponse
    {
        return response()->json($this->installer->update());
    }
}
