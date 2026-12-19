<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';

$pdo = getDb();

$rawDoctorId = $_GET['doctor_id'] ?? '';
if (!ctype_digit((string) $rawDoctorId)) {
    redirect('index.php');
}

$doctorId = (int) $rawDoctorId;

$docStmt = $pdo->prepare(
    'SELECT d.*, s.name AS specialization_name
     FROM doctors d
     INNER JOIN specializations s ON s.id = d.specialization_id
     WHERE d.id = :id'
);
$docStmt->execute([':id' => $doctorId]);
$doctor = $docStmt->fetch();

if (!$doctor) {
    redirect('index.php');
}

$schedulesStmt = $pdo->prepare(
    'SELECT id, work_date, start_time, end_time
     FROM doctor_schedules
     WHERE doctor_id = :doctor_id
     ORDER BY work_date, start_time, id'
);
$schedulesStmt->execute([':doctor_id' => $doctorId]);
$schedules = $schedulesStmt->fetchAll();

$flash = isset($_GET['msg']) ? trim((string) $_GET['msg']) : '';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>График работы — <?= h($doctor['full_name']) ?></title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <h1>График работы врача</h1>
        <p class="meta">
            Врач: <strong><?= h($doctor['full_name']) ?></strong> (<?= h($doctor['specialization_name']) ?>)
        </p>

        <nav class="nav">
            <a href="index.php">К списку врачей</a>
            <a href="procedures.php?doctor_id=<?= $doctorId ?>">Оказанные услуги</a>
            <a href="appointment_form.php">Предварительная запись</a>
        </nav>

        <?php if ($flash === 'created'): ?>
            <div class="alert alert-success">Смена успешно добавлена в график.</div>
        <?php elseif ($flash === 'updated'): ?>
            <div class="alert alert-success">Смена в графике обновлена.</div>
        <?php elseif ($flash === 'deleted'): ?>
            <div class="alert alert-success">Смена удалена из графика.</div>
        <?php endif; ?>

        <?php if (count($schedules) === 0): ?>
            <p class="empty">Для этого врача график работы пока не заполнен.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Дата</th>
                        <th>Начало смены</th>
                        <th>Окончание смены</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($schedules as $row): ?>
                        <?php $schedId = (int) $row['id']; ?>
                        <tr>
                            <td><?= h($row['work_date']) ?></td>
                            <td><?= h($row['start_time']) ?></td>
                            <td><?= h($row['end_time']) ?></td>
                            <td>
                                <div class="actions">
                                    <a class="btn" href="schedule_form.php?doctor_id=<?= $doctorId ?>&id=<?= $schedId ?>">Редактировать</a>
                                    <a class="btn btn-danger" href="schedule_delete.php?doctor_id=<?= $doctorId ?>&id=<?= $schedId ?>">Удалить</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <div class="actions">
            <a class="btn btn-primary" href="schedule_form.php?doctor_id=<?= $doctorId ?>">Добавить</a>
            <a class="btn" href="index.php">Назад к списку врачей</a>
        </div>
    </div>
</body>
</html>
