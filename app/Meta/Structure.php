<?php

namespace App\Meta;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Fetches an account's campaigns, ad sets and ads, saves them by Meta ID and notes status and end-time changes. */
class Structure
{
    /** Meta refuses to list deleted objects, so DELETED is left out; see markMissing(). */
    private const STATUSES = ['ACTIVE', 'PAUSED', 'ARCHIVED', 'IN_PROCESS', 'WITH_ISSUES'];

    private const AD_STATUSES = [...self::STATUSES, 'PENDING_REVIEW', 'DISAPPROVED', 'PREAPPROVED', 'PENDING_BILLING_INFO', 'CAMPAIGN_PAUSED', 'ADSET_PAUSED'];

    private const PAGE = 200;

    private const TRACKED = ['status', 'effective_status', 'end_time'];

    public function __construct(private readonly MetaClient $client) {}

    /** @return array<string, int> how many of each were listed */
    public function collect(string $account, int $runId): array
    {
        $budgets = 'daily_budget,lifetime_budget';

        return [
            'campaigns' => $this->list($account, $runId, 'campaigns', 'campaigns', "id,name,objective,status,effective_status,start_time,stop_time,{$budgets},issues_info", self::STATUSES, fn (array $r) => [
                'objective' => $r['objective'] ?? null, 'start_time' => self::time($r['start_time'] ?? null), 'end_time' => self::time($r['stop_time'] ?? null),
            ] + self::budgets($r)),
            'ad_sets' => $this->list($account, $runId, 'adsets', 'ad_sets', "id,campaign_id,name,optimization_goal,status,effective_status,start_time,end_time,{$budgets},issues_info", [...self::STATUSES, 'CAMPAIGN_PAUSED'], fn (array $r) => [
                'campaign_id' => $r['campaign_id'], 'optimization_goal' => $r['optimization_goal'] ?? null,
                'start_time' => self::time($r['start_time'] ?? null), 'end_time' => self::time($r['end_time'] ?? null),
            ] + self::budgets($r)),
            'ads' => $this->list($account, $runId, 'ads', 'ads', 'id,campaign_id,adset_id,name,status,effective_status,issues_info,ad_review_feedback', self::AD_STATUSES, fn (array $r) => [
                'campaign_id' => $r['campaign_id'], 'ad_set_id' => $r['adset_id'],
                'review_feedback' => isset($r['ad_review_feedback']) ? json_encode($r['ad_review_feedback']) : null,
            ]),
        ];
    }

    private function list(string $account, int $runId, string $edge, string $table, string $fields, array $statuses, callable $map): int
    {
        $started = now();
        $count = 0;
        foreach ($this->client->pages("{$account}/{$edge}", ['fields' => $fields, 'effective_status' => $statuses, 'limit' => self::PAGE]) as $page) {
            $rows = array_map(fn (array $r) => $map($r) + [
                'id' => $r['id'], 'platform' => 'meta', 'ad_account_id' => $account, 'name' => isset($r['name']) ? mb_substr($r['name'], 0, 500) : null,
                'status' => $r['status'] ?? null, 'effective_status' => $r['effective_status'] ?? null,
                'issues' => isset($r['issues_info']) ? json_encode($r['issues_info']) : null,
                'first_seen_at' => $started, 'last_seen_at' => $started,
            ], $page);
            DB::transaction(function () use ($table, $rows, $runId) {
                $this->noteChanges($table, $rows, $runId);
                DB::table($table)->upsert($rows, ['id'], array_values(array_diff(array_keys($rows[0]), ['id', 'first_seen_at'])));
            });
            $count += count($rows);
        }
        // Only reached when every page arrived.
        $this->markMissing($account, $table, $started, $runId);

        return $count;
    }

    private function noteChanges(string $table, array $rows, int $runId): void
    {
        $fields = array_values(array_intersect(self::TRACKED, array_keys($rows[0])));
        $known = DB::table($table)->whereIn('id', array_column($rows, 'id'))->get(['id', ...$fields])->keyBy('id');
        $changes = [];
        foreach ($rows as $row) {
            if (! $old = $known->get($row['id'])) {
                continue;
            }
            foreach ($fields as $field) {
                if ($row[$field] !== $old->$field) {
                    $changes[] = self::change($table, $row['id'], $field, $old->$field, $row[$field], $runId);
                }
            }
        }
        if ($changes !== []) {
            DB::table('ad_changes')->insert($changes);
        }
    }

    /** What Meta no longer lists was deleted there. Left as it was, it would look live for ever. */
    private function markMissing(string $account, string $table, Carbon $started, int $runId): void
    {
        $gone = DB::table($table)->where(['platform' => 'meta', 'ad_account_id' => $account])->where('last_seen_at', '<', $started)
            ->where('status', '!=', 'DELETED')->get(['id', 'status']);
        foreach ($gone->chunk(200) as $chunk) {
            DB::transaction(function () use ($table, $chunk, $runId) {
                DB::table('ad_changes')->insert($chunk->map(fn ($r) => self::change($table, $r->id, 'status', $r->status, 'DELETED', $runId))->values()->all());
                DB::table($table)->whereIn('id', $chunk->pluck('id'))->update(['status' => 'DELETED', 'effective_status' => 'DELETED']);
            });
        }
    }

    private static function change(string $table, string $id, string $field, ?string $old, ?string $new, int $runId): array
    {
        return ['collector_run_id' => $runId, 'entity_type' => $table, 'entity_id' => $id, 'field' => $field, 'old_value' => $old, 'new_value' => $new, 'changed_at' => now()];
    }

    /** Meta's time as India time, or null for none (missing, or 1970). */
    private static function time(?string $value): ?string
    {
        $time = $value ? Carbon::parse($value) : null;

        return $time && $time->getTimestamp() > 0 ? $time->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s') : null;
    }

    /** Budgets are strings in paise; "0" means none is set at this level. */
    private static function budgets(array $r): array
    {
        return ['daily_budget_paise' => ((int) ($r['daily_budget'] ?? 0)) ?: null, 'lifetime_budget_paise' => ((int) ($r['lifetime_budget'] ?? 0)) ?: null];
    }
}
