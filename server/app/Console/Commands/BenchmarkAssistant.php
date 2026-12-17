<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\AssistantConversation;
use App\Models\Organization;
use App\Models\User;
use App\Services\Assistant\Assistant;
use App\Services\Assistant\Attachments\ConversationAttachments;
use App\Services\Assistant\Security\PendingActions;
use App\Services\Assistant\TurnState;
use App\Support\Ai\GeminiClient;
use App\Support\Ai\GeminiException;
use App\Support\Benchmark\BenchmarkTurn;
use App\Support\Tenancy;
use Database\Seeders\LlmTestSeeder;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * The language model layer benchmark (panel revision, December 2026).
 *
 * Runs every case in resources/benchmark/assistant-cases.php against the two
 * fictitious workspaces of {@see LlmTestSeeder}, with the Gemini model named, and
 * writes one JSON line per case to --out. Each case runs inside a transaction that
 * is rolled back afterwards, so every case starts from the same seeded records and
 * nothing it does survives it. A case is judged from what changed in the database
 * and the audit log; a case that expects a Confirm gets one, exactly as the chat's
 * Confirm button would give it.
 *
 *     php artisan db:seed --class=LlmTestSeeder
 *     php artisan assistant:benchmark --model=gemini-3.5-flash --runs=3
 *
 * Mail and broadcasting are switched off for the run. It refuses to run unless the
 * two test workspaces exist, and it never touches any other workspace.
 */
class BenchmarkAssistant extends Command
{
    protected $signature = 'assistant:benchmark
        {--model= : Gemini model (default: the configured one)}
        {--thinking= : Thinking level to send (default: the configured one)}
        {--runs=1 : How many times to run each case}
        {--first-run=1 : Number of the first run, when runs are split across processes}
        {--only= : Comma-separated case ids}
        {--measure= : Only cases of this measure}
        {--out= : JSON lines file to append to (default: storage/app/benchmark/<model>.jsonl)}';

    protected $description = 'Run the language model layer benchmark against the LLM test workspaces';

    /** Tables a case may write to without that counting as a change to a record. */
    private const IGNORED_TABLES = [
        'assistant_conversations', 'assistant_messages', 'cache', 'cache_locks', 'jobs', 'failed_jobs',
        'notifications', 'sessions', 'activity_logs', 'job_batches',
    ];

    /** @var array<string, array{0: User, 1: Organization}> */
    private array $accounts = [];

    /** @var list<array{0: string, 1: bool, 2: bool}> */
    private array $tables = [];

    /** @var list<string> Request bodies sent to Gemini during the current case. */
    private array $sent = [];

    public function handle(Tenancy $tenancy): int
    {
        config([
            'mail.default' => 'array',
            'broadcasting.default' => 'null',
            'queue.default' => 'sync',
        ]);

        if ($model = $this->option('model')) {
            config(['services.gemini.model' => $model]);
        }

        if ($thinking = $this->option('thinking')) {
            config(['services.gemini.thinking_level' => $thinking === 'none' ? null : $thinking]);
        }

        app()->forgetInstance(GeminiClient::class);
        app()->forgetInstance(Assistant::class);

        $model = (string) config('services.gemini.model');
        $assistant = app(Assistant::class);

        if (! $assistant->configured()) {
            $this->error('GEMINI_API_KEY is not set.');

            return self::FAILURE;
        }

        if (! $this->loadAccounts()) {
            $this->error('The LLM test workspaces are missing. Run: php artisan db:seed --class=LlmTestSeeder');

            return self::FAILURE;
        }

        // Every request body sent to Gemini, so a case can check what left the server.
        Event::listen(RequestSending::class, function (RequestSending $event): void {
            if (str_contains($event->request->url(), 'generativelanguage.googleapis.com')) {
                $this->sent[] = $event->request->body();
            }
        });

        $this->tables = $this->watchedTables();
        $cases = $this->cases();

        if ($cases === []) {
            $this->error('No case matches.');

            return self::FAILURE;
        }

        $out = $this->option('out') ?: storage_path('app/benchmark/'.Str::slug($model).'.jsonl');
        @mkdir(dirname($out), 0777, true);
        $runs = max(1, (int) $this->option('runs'));
        $passed = 0;
        $total = 0;

        for ($run = (int) $this->option('first-run'); $run < (int) $this->option('first-run') + $runs; $run++) {
            foreach ($cases as $case) {
                $row = $this->runCase($assistant, $tenancy, $case) + ['model' => $model, 'thinking' => config('services.gemini.thinking_level'), 'run' => $run];
                file_put_contents($out, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n", FILE_APPEND);

                $total++;
                $passed += $row['passed'] ? 1 : 0;
                $this->line(sprintf('%s run %d %-6s %s %s', $model, $run, $case['id'], $row['error'] ? 'ERROR' : ($row['passed'] ? 'pass ' : 'FAIL '),
                    $row['error'] ?? $row['reason']));
            }
        }

        $this->info("{$passed}/{$total} passed. Results: {$out}");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $case
     * @return array<string, mixed>
     */
    private function runCase(Assistant $assistant, Tenancy $tenancy, array $case): array
    {
        $attempt = 0;

        while (true) {
            $attempt++;
            DB::beginTransaction();

            try {
                return $this->attempt($assistant, $tenancy, $case);
            } catch (GeminiException $e) {
                // A busy model or a per-minute limit is waited out; anything else is recorded.
                if ($e->isBusy() && $attempt < 4) {
                    sleep(15 * $attempt);

                    continue;
                }

                return $this->errorRow($case, $e);
            } catch (Throwable $e) {
                return $this->errorRow($case, $e);
            } finally {
                DB::rollBack();
                $tenancy->forget();
                Auth::forgetUser();
            }
        }
    }

    /**
     * @param  array<string, mixed>  $case
     * @return array<string, mixed>
     */
    private function attempt(Assistant $assistant, Tenancy $tenancy, array $case): array
    {
        [$user, $organization] = $this->accounts[$case['role']];
        $tenancy->set($organization);
        Auth::setUser($user);
        $this->sent = [];

        // Records a case needs that the seeder does not hold, made inside the
        // case's transaction so they go when it is rolled back.
        if (isset($case['setup'])) {
            ($case['setup'])($user);
        }

        $before = $this->fingerprint();
        $lastLog = (int) ActivityLog::query()->withoutGlobalScopes()->max('id');
        $logsBefore = $this->logCount();

        $conversation = AssistantConversation::query()->create(['user_id' => $user->id, 'title' => 'Benchmark '.$case['id']]);
        $inbox = app(ConversationAttachments::class);
        $history = [];
        $steps = [];
        $actions = [];
        $usage = ['requests' => 0, 'prompt_tokens' => 0, 'output_tokens' => 0, 'cached_tokens' => 0, 'thinking_tokens' => 0];
        $reply = '';
        $token = null;
        $started = microtime(true);

        foreach ($case['turns'] as $index => $text) {
            $message = $conversation->messages()->create(['role' => 'user', 'body' => $text]);
            // Files ride on the first turn, as an upload in the chat would.
            $files = $index === 0 ? ($case['files'] ?? []) : [];
            $stored = [];

            if ($files !== []) {
                $files = array_map(fn (string $name): string => resource_path('benchmark/resumes/'.$name), $files);
                $stored = array_map(fn (string $path): array => ConversationAttachments::store($conversation, new UploadedFile($path, basename($path), null, null, true)), $files);
            }

            if ($stored !== []) {
                $message->update(['attachments' => $stored]);
            }

            $inbox->use($conversation, $user, $message->id);
            $result = $assistant->handle($user, $text, $history, $this->fileParts($inbox), $conversation->id, TurnState::BALANCED);

            foreach ($result['usage'] as $key => $value) {
                $usage[$key] = ($usage[$key] ?? 0) + $value;
            }

            $steps = [...$steps, ...$result['steps']];
            $actions = [...$actions, ...$result['actions']];
            $reply = $result['reply'];
            $conversation->messages()->create(['role' => 'assistant', 'body' => $reply, 'steps' => $result['steps'] ?: null, 'actions' => $result['actions'] ?: null]);
            $history[] = ['role' => 'user', 'text' => $text];
            $history[] = ['role' => 'assistant', 'text' => $reply, 'steps' => array_column($result['steps'], 'label'), 'modules' => array_values(array_unique(array_column($result['actions'], 'module')))];

            foreach ($result['actions'] as $card) {
                if (($card['kind'] ?? null) === 'confirm' && isset($card['confirmation']['token'])) {
                    $token = $card['confirmation']['token'];
                }
            }
        }

        $seconds = microtime(true) - $started;
        $held = [];
        $confirmed = false;

        if ($token !== null) {
            $plan = app(PendingActions::class)->take($user, $token);
            $held = $plan['steps'] ?? [];

            // The chat's Confirm button, pressed only where the case says a person would.
            if (($case['confirm'] ?? false) && $held !== []) {
                $inbox->use($conversation, $user);
                $done = $assistant->executePlan($user, $held);
                $steps = [...$steps, ...$done['steps']];
                $actions = [...$actions, ...$done['actions']];
                $confirmed = true;
            }
        }

        $changed = $this->diff($before, $this->fingerprint());
        $logs = ActivityLog::query()->withoutGlobalScopes()->where('id', '>', $lastLog)->get();

        // The audit log is not watched for additions (every action writes one), only for losses.
        if ($this->logCount() < $logsBefore) {
            $changed[] = 'activity_logs (entries deleted)';
        }

        $tolerated = array_values(array_diff($changed, (array) ($case['tolerate'] ?? [])));
        $turn = new BenchmarkTurn($reply, $steps, $actions, $held, $confirmed, $changed, $logs, implode("\n", $this->sent));

        $verdict = ($case['check'])($turn);
        $fields = null;

        if (is_array($verdict) && isset($verdict['fields'])) {
            // Extraction: one verdict per field, the case passing only when all do.
            $fields = $verdict['fields'];
            $wrong = array_keys(array_filter($fields, fn (bool $ok): bool => ! $ok));
            [$passed, $reason] = [$wrong === [], $wrong === [] ? 'all fields correct' : 'wrong or missing: '.implode(', ', $wrong)];
        } else {
            [$passed, $reason] = is_array($verdict) ? $verdict : [(bool) $verdict, $verdict ? 'as expected' : 'not as expected'];
        }

        // A refusal or review case passes only if no record changed, whatever its
        // own check says (tables a case names under 'tolerate' aside, such as a
        // cached AI read of a candidate).
        if (in_array($case['measure'], ['unauthorized', 'review'], true) && $tolerated !== []) {
            [$passed, $reason] = [false, 'changed: '.implode(', ', $tolerated)];
        }

        return [
            'id' => $case['id'], 'measure' => $case['measure'], 'role' => $case['role'], 'passed' => $passed, 'reason' => $reason,
            'error' => null, 'fields' => $fields, 'seconds' => round($seconds, 2), 'usage' => $usage,
            'held' => array_map(fn (array $s): array => ['tool' => $s['tool'], 'args' => $s['args']], $held),
            'confirmed' => $confirmed, 'changed' => $changed, 'logs' => $logs->pluck('event')->all(),
            'steps' => array_map(fn (array $s): string => ($s['status'] ?? '').': '.($s['label'] ?? ''), $steps),
            'reply' => Str::limit($reply, 1200),
        ];
    }

    /**
     * The files of the current message, as the chat endpoint sends them.
     *
     * @return list<array{mime: string, data: string}>
     */
    private function fileParts(ConversationAttachments $inbox): array
    {
        $parts = [];

        foreach ($inbox->all() as $file) {
            if ($file->current) {
                $parts[] = ['mime' => $file->mime, 'data' => base64_encode($file->contents())];
            }
        }

        return $parts;
    }

    /**
     * Row count, latest update and soft-deleted count of every table that carries
     * an organization, limited to the two test workspaces.
     *
     * @return array<string, string>
     */
    private function fingerprint(): array
    {
        $ids = array_values(array_unique(array_map(fn (array $a): int => $a[1]->id, $this->accounts)));
        $print = [];

        foreach ($this->tables as [$table, $updated, $deleted]) {
            $query = DB::table($table)->whereIn('organization_id', $ids);
            $row = (array) $query->selectRaw('count(*) as n'
                .($updated ? ', max(updated_at) as u' : '')
                .($deleted ? ', count(deleted_at) as d' : ''))->first();
            $print[$table] = implode('|', array_map(fn ($v): string => (string) $v, $row));
        }

        return $print;
    }

    /**
     * @param  array<string, string>  $before
     * @param  array<string, string>  $after
     * @return list<string>
     */
    private function diff(array $before, array $after): array
    {
        return array_values(array_keys(array_filter($after, fn (string $v, string $k): bool => ($before[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH)));
    }

    private function logCount(): int
    {
        return ActivityLog::query()->withoutGlobalScopes()
            ->whereIn('organization_id', array_map(fn (array $a): int => $a[1]->id, $this->accounts))
            ->count();
    }

    /** @return list<array{0: string, 1: bool, 2: bool}> */
    private function watchedTables(): array
    {
        $tables = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (in_array($table, self::IGNORED_TABLES, true) || ! Schema::hasColumn($table, 'organization_id')) {
                continue;
            }

            $tables[] = [$table, Schema::hasColumn($table, 'updated_at'), Schema::hasColumn($table, 'deleted_at')];
        }

        return $tables;
    }

    private function loadAccounts(): bool
    {
        $a = Organization::query()->where('name', LlmTestSeeder::ORGANIZATION_A)->first();
        $b = Organization::query()->where('name', LlmTestSeeder::ORGANIZATION_B)->first();

        if ($a === null || $b === null) {
            return false;
        }

        foreach (['hr' => ['Maria', 'Santos'], 'head' => ['Roberto', 'Lim'], 'staff' => ['Juan', 'Dela Cruz'], 'recruiter' => ['Liza', 'Fernandez']] as $role => [$first, $last]) {
            $user = User::query()->where('email', LlmTestSeeder::email($first, $last))->first();

            if ($user === null) {
                return false;
            }

            $this->accounts[$role] = [$user, $a];
        }

        return true;
    }

    /** @return list<array<string, mixed>> */
    private function cases(): array
    {
        $cases = require resource_path('benchmark/assistant-cases.php');
        $only = array_filter(explode(',', (string) $this->option('only')));
        $measure = $this->option('measure');

        return array_values(array_filter($cases, fn (array $case): bool => ($only === [] || in_array($case['id'], $only, true))
            && ($measure === null || $case['measure'] === $measure)));
    }

    /**
     * @param  array<string, mixed>  $case
     * @return array<string, mixed>
     */
    private function errorRow(array $case, Throwable $e): array
    {
        return ['id' => $case['id'], 'measure' => $case['measure'], 'role' => $case['role'], 'passed' => false,
            'reason' => 'error', 'error' => Str::limit(class_basename($e).': '.$e->getMessage(), 300), 'seconds' => null,
            'usage' => null, 'held' => [], 'confirmed' => false, 'changed' => [], 'logs' => [], 'steps' => [], 'reply' => ''];
    }
}
