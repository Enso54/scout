<?php

namespace App\Support;

use Closure;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/** Saves campaigns, ad sets and ads by the platform's ID, and notes changes of status and end time in ad_changes. */
final class ObjectStore
{
    /** Noted when they change (each table and platform has some of these). */
    private const TRACKED = ['status', 'effective_status', 'serving_status', 'approval_status', 'end_time'];

    /** Every row needs the same keys, with first_seen_at and last_seen_at. */
    public static function save(string $table, array $rows, int $runId): void
    {
        if ($rows === []) {
            return;
        }
        DB::transaction(function () use ($table, $rows, $runId) {
            self::noteChanges($table, $rows, $runId);
            DB::table($table)->upsert($rows, ['id'], array_values(array_diff(array_keys($rows[0]), ['id', 'first_seen_at'])));
        });
    }

    /**
     * What a complete list no longer has was deleted on the platform. Left as it was, it would look live for ever.
     *
     * @param  ?Closure  $only  narrows the query, when the list covered only part of the table
     */
    public static function markMissing(string $platform, string $account, string $table, DateTimeInterface $started, int $runId, ?Closure $only = null): void
    {
        $gone = DB::table($table)->where(['platform' => $platform, 'ad_account_id' => $account])->where('last_seen_at', '<', $started)
            ->where('status', '!=', 'DELETED')->when($only, $only)->get(['id', 'status']);
        foreach ($gone->chunk(200) as $chunk) {
            DB::transaction(function () use ($table, $chunk, $runId) {
                DB::table('ad_changes')->insert($chunk->map(fn ($r) => self::change($table, $r->id, 'status', $r->status, 'DELETED', $runId))->values()->all());
                DB::table($table)->whereIn('id', $chunk->pluck('id'))->update(['status' => 'DELETED', 'effective_status' => 'DELETED']);
            });
        }
    }

    /**
     * Old figures can belong to things deleted since, which the platform no longer lists. Keep their names, with the
     * status UNKNOWN (never live). Rows that exist are left alone.
     */
    public static function addUnknown(string $platform, string $account, string $table, array $rows, DateTimeInterface $now): void
    {
        $common = ['platform' => $platform, 'ad_account_id' => $account, 'status' => 'UNKNOWN', 'effective_status' => 'UNKNOWN', 'first_seen_at' => $now, 'last_seen_at' => $now];
        DB::table($table)->insertOrIgnore(array_values(array_map(fn (array $r) => $r + $common, $rows)));
    }

    private static function noteChanges(string $table, array $rows, int $runId): void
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

    private static function change(string $table, string $id, string $field, ?string $old, ?string $new, int $runId): array
    {
        return ['collector_run_id' => $runId, 'entity_type' => $table, 'entity_id' => $id, 'field' => $field, 'old_value' => $old, 'new_value' => $new, 'changed_at' => now()];
    }
}
