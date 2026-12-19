<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';

$pdo = getDb();

$stmt = $pdo->prepare(
    'SELECT a.id, a.start_time, a.end_time, a.status,
            d.full_name AS doctor_name,
            sp.name AS specialization_name,
            p.full_name AS patient_name,
            s.title AS service_title
     FROM appointments a
     INNER JOIN doctors d ON d.id = a.doctor_id
     INNER JOIN specializations sp ON sp.id = d.specialization_id
     INNER JOIN patients p ON p.id = a.patient_id
     INNER JOIN services s ON s.id = a.service_id
     ORDER BY a.start_time DESC, a.id DESC'
);
$stmt->execute();
$appointments = $stmt->fetchAll();

$statusLabels = [
    'scheduled' => 'Запланировано',
    'completed' => 'Выполнено',
    'cancelled' => 'Отменено',
    'no_show' => 'Неявка',
];

$flash = isset($_GET['msg']) ? trim((string) $_GET['msg']) : '';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Список предварительных записей</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <h1>Предварительные записи</h1>

        <nav class="nav">
            <a href="index.php">Врачи</a>
            <a href="doctor_form.php">Добавить врача</a>
            <a href="appointment_form.php">Предварительная запись</a>
            <a href="appointments.php">Список записей</a>
        </nav>

        <?php if ($flash === 'created'): ?>
            <div class="alert alert-success">Запись на приём успешно создана.</div>
        <?php endif; ?>

        <?php if (count($appointments) === 0): ?>
            <p class="empty">Записей пока нет.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th class="num">ID</th>
                        <th>Начало</th>
                        <th>Окончание</th>
                        <th>Услуга</th>
                        <th>Врач</th>
                        <th>Пациент</th>
                        <th>Статус</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($appointments as $row): ?>
                        <?php $status = (string) $row['status']; ?>
                        <tr>
                            <td class="num"><?= (int) $row['id'] ?></td>
                            <td><?= h($row['start_time']) ?></td>
                            <td><?= h($row['end_time']) ?></td>
                            <td><?= h($row['service_title']) ?></td>
                            <td><?= h($row['doctor_name']) ?> (<?= h($row['specialization_name']) ?>)</td>
                            <td><?= h($row['patient_name']) ?></td>
                            <td>
                                <span class="badge badge-<?= h($status) ?>">
                                    <?= h($statusLabels[$status] ?? $status) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <div class="actions">
            <a class="btn btn-primary" href="appointment_form.php">Новая запись</a>
            <a class="btn" href="index.php">К списку врачей</a>
        </div>
    </div>
</body>
</html>
