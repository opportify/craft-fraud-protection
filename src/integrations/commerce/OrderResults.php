<?php

namespace opportify\fraudprotection\integrations\commerce;

use craft\db\Query;
use craft\helpers\Db;
use craft\helpers\Json;
use opportify\fraudprotection\screening\Decision;

/**
 * Stores the latest Fraud Protection result of each Commerce order, so it can
 * be shown on the order's control panel page. Only the outcome, risk level,
 * score, factor codes and reason code are stored; no personal data.
 */
final class OrderResults
{
    public const TABLE = '{{%opportify_order_screenings}}';

    /**
     * Saves the result of the latest screening of an order, replacing an
     * earlier one (for example from a declined payment attempt).
     */
    public static function save(int $orderId, Decision $decision): void
    {
        Db::upsert(self::TABLE, ['orderId' => $orderId] + self::toRow($decision));
    }

    /**
     * @return array{outcome: string, score: int|null, level: string|null, factors: list<string>, reason: string|null, dateUpdated: string|null}|null
     */
    public static function find(int $orderId): ?array
    {
        $row = (new Query())
            ->select(['outcome', 'score', 'level', 'factors', 'reason', 'dateUpdated'])
            ->from(self::TABLE)
            ->where(['orderId' => $orderId])
            ->one();

        return is_array($row) ? self::fromRow($row) : null;
    }

    /**
     * @return array{outcome: string, score: int|null, level: string|null, factors: string|null, reason: string|null}
     */
    public static function toRow(Decision $decision): array
    {
        $result = $decision->result;

        return [
            'outcome' => $decision->outcome->value,
            'score' => $result?->score,
            'level' => $result?->level->value,
            'factors' => $result !== null && $result->factors !== [] ? Json::encode($result->factors) : null,
            'reason' => $decision->reason,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{outcome: string, score: int|null, level: string|null, factors: list<string>, reason: string|null, dateUpdated: string|null}
     */
    public static function fromRow(array $row): array
    {
        $factors = is_string($row['factors'] ?? null) ? Json::decodeIfJson($row['factors']) : [];

        return [
            'outcome' => (string) ($row['outcome'] ?? ''),
            'score' => is_numeric($row['score'] ?? null) ? (int) $row['score'] : null,
            'level' => is_string($row['level'] ?? null) ? $row['level'] : null,
            'factors' => is_array($factors) ? array_values(array_filter($factors, 'is_string')) : [],
            'reason' => is_string($row['reason'] ?? null) ? $row['reason'] : null,
            'dateUpdated' => is_string($row['dateUpdated'] ?? null) ? $row['dateUpdated'] : null,
        ];
    }
}
