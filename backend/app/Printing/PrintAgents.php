<?php

namespace App\Printing;

use App\Models\PrintAgent;
use App\Models\Project;
use App\Projects\CurrentProject;
use App\Projects\ProjectScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Pairs print agents with a project (ATB-13.13). The admin makes an agent and gets a one-time code;
 * the agent trades the code for a token and from then on identifies itself with it. The code and the
 * token are random, shown once and stored only as SHA-256 hashes: they are long and random, so a
 * fast hash is enough and lets the agent be found by it.
 */
class PrintAgents
{
    /** Minutes a pairing code can be used. */
    public const CODE_MINUTES = 15;

    /** No 0, O, 1, I or L: the code is typed in by a person. */
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const TOKEN_PREFIX = 'atp_';

    /**
     * Makes an agent waiting to be paired.
     *
     * @return array{agent: PrintAgent, code: string} The code is shown to the admin once
     */
    public function create(string $alias, ?int $userId, PrintFormat $format = PrintFormat::Ticket): array
    {
        $agent = new PrintAgent(['alias' => $alias, 'format' => $format]);
        $agent->created_by = $userId;
        $code = $this->issueCode($agent);
        $agent->save();

        return ['agent' => $agent, 'code' => $code];
    }

    /**
     * A new pairing code for an agent that has not been paired, because the first one ran out or
     * was lost.
     *
     * @return string The code, shown once
     */
    public function renewCode(PrintAgent $agent): string
    {
        $code = $this->issueCode($agent);
        $agent->save();

        return $code;
    }

    /**
     * Trades a pairing code for the agent's token. The code works once and only before it runs out.
     *
     * @return array{agent: PrintAgent, token: string}|null Null when the code is unknown, used or expired
     */
    public function pair(string $code): ?array
    {
        $agent = PrintAgent::query()->withoutGlobalScope(ProjectScope::class)
            ->where('pairing_code_hash', $this->hash(Str::upper(trim($code))))
            ->where('pairing_expires_at', '>', Carbon::now())
            ->whereNull('token_hash')->whereNull('revoked_at')
            ->first();
        if ($agent === null) {
            return null;
        }

        $project = Project::query()->find($agent->project_id);
        if ($project === null) {
            return null;
        }

        $token = self::TOKEN_PREFIX.Str::random(40);
        app(CurrentProject::class)->runAs($project, function () use ($agent, $token): void {
            $agent->forceFill([
                'token_hash' => $this->hash($token), 'pairing_code_hash' => null, 'pairing_expires_at' => null,
                'paired_at' => Carbon::now(), 'last_seen_at' => Carbon::now(),
            ])->save();
        });

        return ['agent' => $agent, 'token' => $token];
    }

    /** Cuts the agent off: its token stops working at once and cannot be brought back. */
    public function revoke(PrintAgent $agent): void
    {
        $agent->forceFill([
            'revoked_at' => Carbon::now(), 'token_hash' => null, 'pairing_code_hash' => null, 'pairing_expires_at' => null,
        ])->save();
    }

    /** The agent a token belongs to, in any project; null for an unknown or revoked token. */
    public function byToken(string $token): ?PrintAgent
    {
        if (! str_starts_with($token, self::TOKEN_PREFIX)) {
            return null;
        }

        return PrintAgent::query()->withoutGlobalScope(ProjectScope::class)
            ->where('token_hash', $this->hash($token))->whereNull('revoked_at')->first();
    }

    private function issueCode(PrintAgent $agent): string
    {
        $code = '';
        for ($i = 0; $i < 10; $i++) {
            $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }
        $agent->pairing_code_hash = $this->hash($code);
        $agent->pairing_expires_at = Carbon::now()->addMinutes(self::CODE_MINUTES);

        return $code;
    }

    private function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }
}
