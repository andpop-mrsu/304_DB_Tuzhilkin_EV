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

$procStmt = $pdo->prepare(
    'SELECT cp.id, cp.performed_at, cp.actual_price, cp.doctor_percent,
            s.title AS service_title, p.full_name AS patient_name
     FROM completed_procedures cp
     INNER JOIN services s ON s.id = cp.service_id
     INNER JOIN patients p ON p.id = cp.patient_id
     WHERE cp.doctor_id = :doctor_id
     ORDER BY cp.performed_at DESC, cp.id DESC'
);
$procStmt->execute([':doctor_id' => $doctorId]);
$procedures = $procStmt->fetchAll();

$totalRevenue = 0.0;
$totalSalary = 0.0;
foreach ($procedures as $row) {
    $price = (float) $row['actual_price'];
    $percent = (float) $row['doctor_percent'];
    $totalRevenue += $price;
    $totalSalary += $price * $percent / 100.0;
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Оказанные услуги — <?= h($doctor['full_name']) ?></title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <h1>Оказанные услуги врача</h1>
        <p class="meta">
            Врач: <strong><?= h($doctor['full_name']) ?></strong> (<?= h($doctor['specialization_name']) ?>)
        </p>

        <nav class="nav">
            <a href="index.php">К списку врачей</a>
            <a href="schedule.php?doctor_id=<?= $doctorId ?>">График врача</a>
            <a href="appointment_form.php">Предварительная запись</a>
        </nav>

        <?php if (count($procedures) === 0): ?>
            <p class="empty">У этого врача пока нет оказанных услуг.</p>
        <?php else: ?>
            <div class="summary">
                Всего процедур: <strong><?= count($procedures) ?></strong> |
                Общая сумма: <strong><?= number_format($totalRevenue, 2, '.', ' ') ?> ₽</strong> |
                Начислено врачу: <strong><?= number_format($totalSalary, 2, '.', ' ') ?> ₽</strong>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>Дата</th>
                        <th>Услуга</th>
                        <th>Пациент</th>
                        <th class="num">Стоимость</th>
                        <th class="num">Процент, %</th>
                        <th class="num">Начисление</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($procedures as $row): ?>
                        <?php $earning = (float) $row['actual_price'] * (float) $row['doctor_percent'] / 100.0; ?>
                        <tr>
                            <td><?= h($row['performed_at']) ?></td>
                            <td><?= h($row['service_title']) ?></td>
                            <td><?= h($row['patient_name']) ?></td>
                            <td class="num"><?= number_format((float) $row['actual_price'], 2, '.', ' ') ?> ₽</td>
                            <td class="num"><?= number_format((float) $row['doctor_percent'], 1, '.', '') ?></td>
                            <td class="num"><?= number_format($earning, 2, '.', ' ') ?> ₽</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <a class="btn" href="index.php">Назад к списку врачей</a>
    </div>
</body>
</html>
