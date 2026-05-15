<?php
if (!defined('APP_SECURE')) {
    exit('Direct access denied.');
}

/**
 * Attempts to claim a one-time credit lock for a user + offer.
 *
 * Returns true if this credit is allowed.
 * Returns false if the user was already credited for this same offer.
 *
 * IMPORTANT:
 * Call this inside the same DB transaction where you credit the user's balance.
 */
function claimOfferCreditLock(
    PDO $pdo,
    int $userId,
    string $offerType,
    int $offerId,
    ?int $participationId = null,
    ?int $postbackId = null,
    string $source = 'manual'
): bool {
    $offerType = strtolower(trim($offerType));
    $source = strtolower(trim($source));

    if ($userId <= 0 || $offerId <= 0 || $offerType === '') {
        return false;
    }

    try {
        $stmt = $pdo->prepare("
            INSERT INTO offer_credit_locks
                (user_id, offer_type, offer_id, participation_id, postback_id, source)
            VALUES
                (?, ?, ?, ?, ?, ?)
        ");

        return $stmt->execute([
            $userId,
            $offerType,
            $offerId,
            $participationId,
            $postbackId,
            $source
        ]);
    } catch (PDOException $e) {
        /*
         * MySQL duplicate key error:
         * SQLSTATE 23000 means the unique_user_offer_credit lock already exists.
         */
        if ($e->getCode() === '23000') {
            return false;
        }

        throw $e;
    }
}