<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';

$pdo = getDb();

$rawDoctorId = $_GET['doctor_id'] ?? $_POST['doctor_id'] ?? '';
$rawId = $_GET['id'] ?? $_POST['id'] ?? '';

if (!ctype_digit((string) $rawDoctorId) || !ctype_digit((string) $rawId)) {
    redirect('index.php');
}

$doctorId = (int) $rawDoctorId;
$scheduleId = (int) $rawId;

$stmt = $pdo->prepare(
    'SELECT ds.*, d.full_name
     FROM doctor_schedules ds
     INNER JOIN doctors d ON d.id = ds.doctor_id
     WHERE ds.id = :id AND ds.doctor_id = :doctor_id'
);
$stmt->execute([':id' => $scheduleId, ':doctor_id' => $doctorId]);
$schedule = $stmt->fetch();

if (!$schedule) {
    redirect('schedule.php?doctor_id=' . $doctorId);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $deleteStmt = $pdo->prepare('DELETE FROM doctor_schedules WHERE id = :id AND doctor_id = :doctor_id');
    $deleteStmt->execute([':id' => $scheduleId, ':doctor_id' => $doctorId]);
    redirect('schedule.php?doctor_id=' . $doctorId . '&msg=deleted');
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Удаление смены</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <h1>Удаление смены из графика</h1>

        <div class="summary">
            Врач: <strong><?= h($schedule['full_name']) ?></strong><br>
            Дата: <?= h($schedule['work_date']) ?><br>
            Время: <?= h($schedule['start_time']) ?> – <?= h($schedule['end_time']) ?>
        </div>

        <p>Вы действительно хотите удалить эту смену из графика?</p>

        <form class="form-actions" method="post" action="schedule_delete.php?doctor_id=<?= $doctorId ?>&id=<?= $scheduleId ?>">
            <input type="hidden" name="doctor_id" value="<?= $doctorId ?>">
            <input type="hidden" name="id" value="<?= $scheduleId ?>">
            <button class="btn btn-danger" type="submit">Подтвердить удаление</button>
            <a class="btn" href="schedule.php?doctor_id=<?= $doctorId ?>">Отмена</a>
        </form>
    </div>
</body>
</html>
