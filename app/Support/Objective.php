<?php

namespace App\Support;

/** Campaign objectives (Meta's current and older names) in groups, and the result that counts for each. */
enum Objective: string
{
    case Awareness = 'awareness';
    case Engagement = 'engagement';
    case Traffic = 'traffic';
    case Leads = 'leads';
    case Other = 'other';

    public static function of(?string $objective): self
    {
        return match ($objective) {
            'OUTCOME_AWARENESS', 'BRAND_AWARENESS', 'REACH', 'LOCAL_AWARENESS' => self::Awareness,
            'OUTCOME_ENGAGEMENT', 'POST_ENGAGEMENT', 'PAGE_LIKES', 'EVENT_RESPONSES', 'MESSAGES', 'VIDEO_VIEWS' => self::Engagement,
            'OUTCOME_TRAFFIC', 'LINK_CLICKS' => self::Traffic,
            'OUTCOME_LEADS', 'LEAD_GENERATION' => self::Leads,
            default => self::Other,
        };
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** What one result is, in words. */
    public function resultLabel(): string
    {
        return match ($this) {
            self::Awareness => 'Reach',
            self::Engagement => 'Engagements',
            self::Traffic, self::Other => 'Link clicks',
            self::Leads => 'Leads',
        };
    }

    public function costLabel(): string
    {
        return match ($this) {
            self::Awareness => 'Cost per 1,000 reach',
            self::Engagement => 'Cost per engagement',
            self::Traffic, self::Other => 'Cost per link click',
            self::Leads => 'Cost per lead',
        };
    }

    /** Rupees per result (per 1,000 for reach); null when there were none. */
    public function cost(float $spend, int $results): ?float
    {
        return $results > 0 ? $spend / $results * ($this === self::Awareness ? 1000 : 1) : null;
    }

    /**
     * The day's results for this objective, from an Insights row.
     *
     * Most "leads" campaigns here ask for phone calls or WhatsApp chats, which Meta doesn't count as leads, so a lead
     * is a form or website lead, a call, or a chat started. The three action types don't overlap.
     */
    public function results(array $row): int
    {
        $actions = array_column($row['actions'] ?? [], 'value', 'action_type');
        $sum = fn (string ...$types) => array_sum(array_map(fn ($t) => (int) ($actions[$t] ?? 0), $types));

        return match ($this) {
            self::Awareness => (int) ($row['reach'] ?? 0),
            self::Engagement => $sum('post_engagement'),
            self::Traffic, self::Other => (int) ($row['inline_link_clicks'] ?? 0),
            self::Leads => $sum('lead', 'click_to_call_call_confirm', 'onsite_conversion.messaging_conversation_started_7d'),
        };
    }
}
