<?php
namespace App\Models;
use PDO;

class GatewayTransactionModel
{
    private PDO $db;
    private string $table = 'gateway_transactions';

    public function __construct(PDO $db) { $this->db = $db; }

    /**
     * Logs the raw response from the payment gateway.
     */
    public function logTransaction(string $orderId, string $response, string $status, ?string $paymentIds = null): bool
    {
        $sql = "
            INSERT INTO {$this->table} (order_id, payment_id, gateway_response, status)
            VALUES (:order_id, :payment_ids, :response, :status)
        ";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':order_id'   => $orderId,
            ':payment_ids'=> $paymentIds,
            ':response'   => $response,
            ':status'     => $status
        ]);
    }
}