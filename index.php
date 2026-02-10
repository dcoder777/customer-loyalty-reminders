<?php

declare(strict_types=1);

$config = require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
require __DIR__ . '/lib/CustomerRepository.php';
require __DIR__ . '/lib/NotificationManager.php';

$pdo = getPdo($config['db']);
$repository = new CustomerRepository($pdo);
$notifier = new NotificationManager();

$flash = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        switch ($action) {
            case 'add_customer':
                $repository->createCustomer(
                    trim($_POST['name'] ?? ''),
                    trim($_POST['phone'] ?? ''),
                    trim($_POST['email'] ?? ''),
                    $_POST['last_purchase_date'] ?? date('Y-m-d')
                );
                $flash = ['type' => 'success', 'text' => 'Customer added.'];
                break;

            case 'add_purchase':
                $customerId = (int) ($_POST['customer_id'] ?? 0);
                $pointsMode = $_POST['points_mode'] ?? 'automatic';
                $points = $pointsMode === 'manual'
                    ? (int) ($_POST['manual_points'] ?? 0)
                    : (int) $config['defaults']['auto_points_per_purchase'];

                $repository->addPurchase($customerId, max(0, $points), $pointsMode === 'manual', $_POST['purchase_date'] ?? null);
                $flash = ['type' => 'success', 'text' => 'Purchase saved and points awarded.'];
                break;

            case 'add_reminder':
                $repository->createReminder(
                    (int) ($_POST['customer_id'] ?? 0),
                    $_POST['reminder_type'] ?? 'refill',
                    $_POST['channel'] ?? 'email',
                    $_POST['scheduled_for'] ?? date('Y-m-d'),
                    trim($_POST['message'] ?? '')
                );
                $flash = ['type' => 'success', 'text' => 'Reminder scheduled.'];
                break;

            case 'send_due_reminders':
                $due = $repository->dueUnsentReminders();
                $sentCount = 0;

                foreach ($due as $reminder) {
                    $result = $notifier->dispatch($reminder['channel'], $reminder, $reminder['message']);
                    $repository->logNotification((int) $reminder['id'], $reminder['channel'], json_encode($result), $result['success'] ? 'success' : 'failed');

                    if ($result['success']) {
                        $repository->markReminderSent((int) $reminder['id']);
                        $sentCount++;
                    }
                }

                $flash = ['type' => 'success', 'text' => sprintf('%d reminder(s) dispatched via mock integrations.', $sentCount)];
                break;
        }
    } catch (Throwable $e) {
        $flash = ['type' => 'error', 'text' => 'Operation failed: ' . $e->getMessage()];
    }
}

$customers = $repository->allCustomersWithPoints();
$frequent = $repository->frequentCustomers();
$upcoming = $repository->upcomingReminders((int) $config['defaults']['reminder_window_days']);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Customer Loyalty & Reminder System</title>
    <style>
        :root { color-scheme: light; }
        body { font-family: Arial, sans-serif; margin: 0; background: #f3f5f9; color: #1d2939; }
        .container { max-width: 1100px; margin: 0 auto; padding: 1rem; }
        .grid { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 1rem; }
        .card { background: white; border-radius: .75rem; box-shadow: 0 1px 3px rgba(0,0,0,.08); padding: 1rem; }
        .col-4 { grid-column: span 4; }
        .col-6 { grid-column: span 6; }
        .col-8 { grid-column: span 8; }
        .col-12 { grid-column: span 12; }
        h1, h2 { margin-top: 0; }
        label { display: block; margin-bottom: .25rem; font-size: .875rem; }
        input, select, textarea, button {
            width: 100%; padding: .6rem; border: 1px solid #d0d5dd; border-radius: .5rem; box-sizing: border-box; margin-bottom: .75rem;
        }
        button { background: #0f62fe; color: #fff; border: none; cursor: pointer; }
        .muted { color: #667085; font-size: .9rem; }
        table { width: 100%; border-collapse: collapse; font-size: .9rem; }
        th, td { text-align: left; padding: .5rem; border-bottom: 1px solid #eaecf0; }
        .points { font-weight: bold; color: #0f62fe; }
        .success, .error { padding: .75rem; border-radius: .5rem; margin-bottom: 1rem; }
        .success { background: #ecfdf3; color: #067647; }
        .error { background: #fef3f2; color: #b42318; }

        @media (max-width: 860px) {
            .col-4, .col-6, .col-8, .col-12 { grid-column: span 12; }
            table { display: block; overflow-x: auto; }
        }
    </style>
</head>
<body>
<div class="container">
    <h1>Customer Loyalty & Reminder System</h1>
    <p class="muted">Track customers, award points per purchase, and send refill/repeat visit reminders.</p>

    <?php if ($flash): ?>
        <div class="<?= $flash['type'] === 'success' ? 'success' : 'error' ?>"><?= htmlspecialchars($flash['text']) ?></div>
    <?php endif; ?>

    <div class="grid">
        <section class="card col-4">
            <h2>Add Customer</h2>
            <form method="post">
                <input type="hidden" name="action" value="add_customer">
                <label>Name</label>
                <input name="name" required>
                <label>Phone</label>
                <input name="phone" type="tel" required>
                <label>Email</label>
                <input name="email" type="email" required>
                <label>Last Purchase Date</label>
                <input name="last_purchase_date" type="date" value="<?= date('Y-m-d') ?>" required>
                <button type="submit">Save Customer</button>
            </form>
        </section>

        <section class="card col-4">
            <h2>Award Points</h2>
            <form method="post">
                <input type="hidden" name="action" value="add_purchase">
                <label>Customer</label>
                <select name="customer_id" required>
                    <option value="">Select customer</option>
                    <?php foreach ($customers as $customer): ?>
                        <option value="<?= (int) $customer['id'] ?>"><?= htmlspecialchars($customer['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <label>Points Entry</label>
                <select name="points_mode">
                    <option value="automatic">Automatic (<?= (int) $config['defaults']['auto_points_per_purchase'] ?> points)</option>
                    <option value="manual">Manual</option>
                </select>
                <label>Manual Points (if manual mode)</label>
                <input type="number" name="manual_points" min="0" value="0">
                <label>Purchase Date</label>
                <input type="date" name="purchase_date" value="<?= date('Y-m-d') ?>">
                <button type="submit">Add Purchase</button>
            </form>
        </section>

        <section class="card col-4">
            <h2>Schedule Reminder</h2>
            <form method="post">
                <input type="hidden" name="action" value="add_reminder">
                <label>Customer</label>
                <select name="customer_id" required>
                    <option value="">Select customer</option>
                    <?php foreach ($customers as $customer): ?>
                        <option value="<?= (int) $customer['id'] ?>"><?= htmlspecialchars($customer['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <label>Reminder Type</label>
                <select name="reminder_type">
                    <option value="refill">Refill</option>
                    <option value="repeat_visit">Repeat Visit</option>
                </select>
                <label>Channel</label>
                <select name="channel">
                    <option value="email">Email</option>
                    <option value="sms">SMS</option>
                </select>
                <label>Scheduled For</label>
                <input type="date" name="scheduled_for" value="<?= date('Y-m-d') ?>" required>
                <label>Message</label>
                <textarea name="message" rows="3" required></textarea>
                <button type="submit">Schedule Reminder</button>
            </form>
            <form method="post">
                <input type="hidden" name="action" value="send_due_reminders">
                <button type="submit">Send Due Reminders (Mock)</button>
            </form>
        </section>

        <section class="card col-8">
            <h2>Customer List & Loyalty Points</h2>
            <table>
                <thead>
                <tr>
                    <th>Name</th>
                    <th>Phone</th>
                    <th>Email</th>
                    <th>Last Purchase</th>
                    <th>Purchases</th>
                    <th>Total Points</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($customers as $customer): ?>
                    <tr>
                        <td><?= htmlspecialchars($customer['name']) ?></td>
                        <td><?= htmlspecialchars($customer['phone']) ?></td>
                        <td><?= htmlspecialchars($customer['email']) ?></td>
                        <td><?= htmlspecialchars((string) $customer['last_purchase_date']) ?></td>
                        <td><?= (int) $customer['purchase_count'] ?></td>
                        <td class="points"><?= (int) $customer['total_points'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <section class="card col-4">
            <h2>Dashboard</h2>
            <h3>Frequent Customers</h3>
            <ul>
                <?php foreach ($frequent as $customer): ?>
                    <li><?= htmlspecialchars($customer['name']) ?> — <?= (int) $customer['purchases'] ?> purchases (<?= (int) $customer['points'] ?> pts)</li>
                <?php endforeach; ?>
            </ul>

            <h3>Upcoming Reminders</h3>
            <ul>
                <?php foreach ($upcoming as $reminder): ?>
                    <li><?= htmlspecialchars($reminder['scheduled_for']) ?>: <?= htmlspecialchars($reminder['customer_name']) ?> (<?= htmlspecialchars($reminder['channel']) ?>)</li>
                <?php endforeach; ?>
            </ul>
        </section>
    </div>
</div>
</body>
</html>
