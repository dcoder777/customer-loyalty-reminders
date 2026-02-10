<?php

declare(strict_types=1);

final class CustomerRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function createCustomer(string $name, string $phone, string $email, string $lastPurchaseDate): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO customers (name, phone, email, last_purchase_date) VALUES (:name, :phone, :email, :last_purchase_date)'
        );
        $stmt->execute([
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'last_purchase_date' => $lastPurchaseDate,
        ]);
    }

    public function addPurchase(int $customerId, int $points, bool $manualEntry, ?string $purchaseDate = null): void
    {
        $purchaseDate = $purchaseDate ?: date('Y-m-d');

        $stmt = $this->pdo->prepare(
            'INSERT INTO purchases (customer_id, purchase_date, points_awarded, entry_type) VALUES (:customer_id, :purchase_date, :points_awarded, :entry_type)'
        );
        $stmt->execute([
            'customer_id' => $customerId,
            'purchase_date' => $purchaseDate,
            'points_awarded' => $points,
            'entry_type' => $manualEntry ? 'manual' : 'automatic',
        ]);

        $update = $this->pdo->prepare('UPDATE customers SET last_purchase_date = :purchase_date WHERE id = :id');
        $update->execute(['purchase_date' => $purchaseDate, 'id' => $customerId]);
    }

    public function createReminder(int $customerId, string $type, string $channel, string $scheduledFor, string $message): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO reminders (customer_id, reminder_type, channel, scheduled_for, message) VALUES (:customer_id, :reminder_type, :channel, :scheduled_for, :message)'
        );
        $stmt->execute([
            'customer_id' => $customerId,
            'reminder_type' => $type,
            'channel' => $channel,
            'scheduled_for' => $scheduledFor,
            'message' => $message,
        ]);
    }

    public function allCustomersWithPoints(): array
    {
        $sql = <<<SQL
SELECT c.id,
       c.name,
       c.phone,
       c.email,
       c.last_purchase_date,
       COALESCE(SUM(p.points_awarded), 0) AS total_points,
       COUNT(p.id) AS purchase_count
FROM customers c
LEFT JOIN purchases p ON p.customer_id = c.id
GROUP BY c.id
ORDER BY c.name ASC
SQL;
        return $this->pdo->query($sql)->fetchAll();
    }

    public function frequentCustomers(int $limit = 5): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.name, COUNT(p.id) AS purchases, COALESCE(SUM(p.points_awarded), 0) AS points
             FROM customers c
             INNER JOIN purchases p ON p.customer_id = c.id
             GROUP BY c.id
             ORDER BY purchases DESC, points DESC
             LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function upcomingReminders(int $daysAhead = 14): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.id, c.name AS customer_name, r.reminder_type, r.channel, r.scheduled_for, r.status, r.message
             FROM reminders r
             INNER JOIN customers c ON c.id = r.customer_id
             WHERE r.scheduled_for BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL :days DAY)
             ORDER BY r.scheduled_for ASC'
        );
        $stmt->bindValue('days', $daysAhead, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function dueUnsentReminders(): array
    {
        $sql = 'SELECT r.id, c.name, c.phone, c.email, r.channel, r.message
                FROM reminders r
                INNER JOIN customers c ON c.id = r.customer_id
                WHERE r.scheduled_for <= CURDATE() AND r.status = "pending"';
        return $this->pdo->query($sql)->fetchAll();
    }

    public function markReminderSent(int $reminderId): void
    {
        $stmt = $this->pdo->prepare('UPDATE reminders SET status = "sent", sent_at = NOW() WHERE id = :id');
        $stmt->execute(['id' => $reminderId]);
    }

    public function logNotification(int $reminderId, string $channel, string $payload, string $status): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO notification_logs (reminder_id, channel, payload, status) VALUES (:reminder_id, :channel, :payload, :status)'
        );
        $stmt->execute([
            'reminder_id' => $reminderId,
            'channel' => $channel,
            'payload' => $payload,
            'status' => $status,
        ]);
    }
}
