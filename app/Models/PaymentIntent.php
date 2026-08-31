<?php

namespace App\Models;

use PDO;

/**
 * A durable record of an in-flight online payment.
 *
 * This replaces $_SESSION['payment_transaction']. A session cannot do the job:
 *   - the Benefit gateway calls the merchant notification URL server-to-server,
 *     with no browser cookie, so the session there is not the parent's;
 *   - the success page had nothing to authorise against, so any order reference
 *     rendered — and emailed — someone else's receipt;
 *   - two callbacks arriving together both passed the "is it still in session?"
 *     check and both recorded a full set of payments.
 *
 * A row keyed by the gateway reference fixes all three.
 */
class PaymentIntent
{
    private PDO $db;
    private string $table = 'payment_intent';

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Opens an intent before the parent is sent to the gateway.
     * The reference is unique, so a replayed checkout cannot open a second one.
     */
    public function create(
        string $reference,
        int $parentId,
        int $studentId,
        string $gateway,
        float $amount,
        array $payload
    ): bool {
        $stmt = $this->db->prepare(
            "INSERT INTO {$this->table}
                (reference, parent_id, student_id, gateway, amount, payload, status, created_at)
             VALUES (:ref, :parent, :student, :gateway, :amount, :payload, 'pending', NOW())"
        );

        return $stmt->execute([
            ':ref'     => $reference,
            ':parent'  => $parentId,
            ':student' => $studentId,
            ':gateway' => $gateway,
            ':amount'  => $amount,
            ':payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);
    }

    public function findByReference(string $reference): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE reference = :ref");
        $stmt->execute([':ref' => $reference]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        $row['payload'] = json_decode($row['payload'] ?? '[]', true) ?: [];
        return $row;
    }

    /**
     * Atomically claims an intent for settlement.
     *
     * Only the first caller to move it out of 'pending' gets true; a duplicate
     * callback gets false and must not record anything. This is the compare-and-set
     * that makes double-charging impossible even under simultaneous callbacks.
     */
    public function claimForProcessing(string $reference): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE {$this->table}
                SET status = 'processing'
              WHERE reference = :ref
                AND status = 'pending'"
        );
        $stmt->execute([':ref' => $reference]);

        return $stmt->rowCount() === 1;
    }

    /** Records the payment ids this intent produced and closes it. */
    public function markCompleted(string $reference, array $paymentIds): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE {$this->table}
                SET status = 'completed', payment_ids = :ids, completed_at = NOW()
              WHERE reference = :ref"
        );

        return $stmt->execute([
            ':ref' => $reference,
            ':ids' => implode('-', $paymentIds),
        ]);
    }

    /**
     * Returns a claimed intent to 'pending' when settlement failed part-way, so a
     * retry or a manual replay can pick it up again.
     */
    public function release(string $reference): void
    {
        $stmt = $this->db->prepare(
            "UPDATE {$this->table} SET status = 'pending' WHERE reference = :ref AND status = 'processing'"
        );
        $stmt->execute([':ref' => $reference]);
    }

    public function markFailed(string $reference): void
    {
        $stmt = $this->db->prepare(
            "UPDATE {$this->table} SET status = 'failed' WHERE reference = :ref AND status IN ('pending','processing')"
        );
        $stmt->execute([':ref' => $reference]);
    }

    public function markCancelled(string $reference): void
    {
        $stmt = $this->db->prepare(
            "UPDATE {$this->table} SET status = 'cancelled' WHERE reference = :ref AND status = 'pending'"
        );
        $stmt->execute([':ref' => $reference]);
    }

    /**
     * Claims the right to send the e-receipt exactly once.
     * Returns false on every subsequent call, so refreshing the success page
     * cannot email the parent again.
     */
    public function claimReceiptSend(string $reference): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE {$this->table}
                SET receipt_sent_at = NOW()
              WHERE reference = :ref
                AND receipt_sent_at IS NULL"
        );
        $stmt->execute([':ref' => $reference]);

        return $stmt->rowCount() === 1;
    }

    /** Stores the gateway's own identifier alongside the intent (Benefit payment id). */
    public function attachGatewayReference(string $reference, string $gatewayRef): void
    {
        $stmt = $this->db->prepare(
            "UPDATE {$this->table}
                SET payload = JSON_SET(payload, '$.gateway_reference', :gref)
              WHERE reference = :ref"
        );
        $stmt->execute([':ref' => $reference, ':gref' => $gatewayRef]);
    }
}
