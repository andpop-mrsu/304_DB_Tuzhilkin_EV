<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';

$pdo = getDb();

$rawDoctorId = $_GET['doctor_id'] ?? $_POST['doctor_id'] ?? '';
if (!ctype_digit((string) $rawDoctorId)) {
    redirect('index.php');
}
$doctorId = (int) $rawDoctorId;

$docStmt = $pdo->prepare('SELECT * FROM doctors WHERE id = :id');
$docStmt->execute([':id' => $doctorId]);
$doctor = $docStmt->fetch();
if (!$doctor) {
    redirect('index.php');
}

$rawId = $_GET['id'] ?? $_POST['id'] ?? '';
$isEdit = false;
$scheduleId = null;

$form = [
    'work_date' => date('Y-m-d', strtotime('+1 day')),
    'start_time' => '09:00',
    'end_time' => '15:00',
];
$errors = [];

if ((string) $rawId !== '') {
    if (!ctype_digit((string) $rawId)) {
        redirect('schedule.php?doctor_id=' . $doctorId);
    }
    $scheduleId = (int) $rawId;
    $stmt = $pdo->prepare('SELECT * FROM doctor_schedules WHERE id = :id AND doctor_id = :doctor_id');
    $stmt->execute([':id' => $scheduleId, ':doctor_id' => $doctorId]);
    $existing = $stmt->fetch();
    if (!$existing) {
        redirect('schedule.php?doctor_id=' . $doctorId);
    }
    $isEdit = true;
    $form = [
        'work_date' => (string) $existing['work_date'],
        'start_time' => (string) $existing['start_time'],
        'end_time' => (string) $existing['end_time'],
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['work_date'] = trim((string) ($_POST['work_date'] ?? ''));
    $form['start_time'] = trim((string) ($_POST['start_time'] ?? ''));
    $form['end_time'] = trim((string) ($_POST['end_time'] ?? ''));

    if ($form['work_date'] === '') {
        $errors[] = 'Укажите дату работы.';
    }
    if ($form['start_time'] === '' || $form['end_time'] === '') {
        $errors[] = 'Укажите время начала и окончания смены.';
    } elseif ($form['end_time'] <= $form['start_time']) {
        $errors[] = 'Время окончания должно быть позже времени начала.';
    }

    if (count($errors) === 0) {
        if ($isEdit && $scheduleId !== null) {
            $overlapStmt = $pdo->prepare(
                'SELECT COUNT(*) FROM doctor_schedules
                 WHERE doctor_id = :doctor_id
                   AND work_date = :work_date
                   AND id != :id
                   AND start_time < :end_time
                   AND end_time > :start_time'
            );
            $overlapStmt->execute([
                ':doctor_id' => $doctorId,
                ':work_date' => $form['work_date'],
                ':id' => $scheduleId,
                ':start_time' => $form['start_time'],
                ':end_time' => $form['end_time'],
            ]);
        } else {
            $overlapStmt = $pdo->prepare(
                'SELECT COUNT(*) FROM doctor_schedules
                 WHERE doctor_id = :doctor_id
                   AND work_date = :work_date
                   AND start_time < :end_time
                   AND end_time > :start_time'
            );
            $overlapStmt->execute([
                ':doctor_id' => $doctorId,
                ':work_date' => $form['work_date'],
                ':start_time' => $form['start_time'],
                ':end_time' => $form['end_time'],
            ]);
        }

        if ((int) $overlapStmt->fetchColumn() > 0) {
            $errors[] = 'Этот интервал пересекается с другой сменой врача в выбранную дату.';
        }
    }

    if (count($errors) === 0) {
        if ($isEdit && $scheduleId !== null) {
            $updateStmt = $pdo->prepare(
                'UPDATE doctor_schedules
                 SET work_date = :work_date, start_time = :start_time, end_time = :end_time
                 WHERE id = :id AND doctor_id = :doctor_id'
            );
            $updateStmt->execute([
                ':work_date' => $form['work_date'],
                ':start_time' => $form['start_time'],
                ':end_time' => $form['end_time'],
                ':id' => $scheduleId,
                ':doctor_id' => $doctorId,
            ]);
            redirect('schedule.php?doctor_id=' . $doctorId . '&msg=updated');
        } else {
            $insertStmt = $pdo->prepare(
                'INSERT INTO doctor_schedules (doctor_id, work_date, start_time, end_time)
                 VALUES (:doctor_id, :work_date, :start_time, :end_time)'
            );
            $insertStmt->execute([
                ':doctor_id' => $doctorId,
                ':work_date' => $form['work_date'],
                ':start_time' => $form['start_time'],
                ':end_time' => $form['end_time'],
            ]);
            redirect('schedule.php?doctor_id=' . $doctorId . '&msg=created');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $isEdit ? 'Редактирование смены' : 'Добавление смены' ?></title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <h1><?= $isEdit ? 'Редактирование смены в графике' : 'Добавление смены в график' ?></h1>
        <p class="meta">Врач: <strong><?= h($doctor['full_name']) ?></strong></p>

        <nav class="nav">
            <a href="schedule.php?doctor_id=<?= $doctorId ?>">К графику врача</a>
            <a href="index.php">К списку врачей</a>
        </nav>

        <?php if (count($errors) > 0): ?>
            <div class="alert alert-error">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= h($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form class="form-grid" method="post" action="schedule_form.php?doctor_id=<?= $doctorId ?><?= $isEdit ? '&id=' . (int) $scheduleId : '' ?>">
            <input type="hidden" name="doctor_id" value="<?= $doctorId ?>">
            <?php if ($isEdit && $scheduleId !== null): ?>
                <input type="hidden" name="id" value="<?= $scheduleId ?>">
            <?php endif; ?>

            <div class="form-group">
                <label for="work_date">Дата</label>
                <input type="date" id="work_date" name="work_date" value="<?= h($form['work_date']) ?>" required>
            </div>

            <div class="form-group">
                <label for="start_time">Время начала</label>
                <input type="time" id="start_time" name="start_time" value="<?= h($form['start_time']) ?>" required>
            </div>

            <div class="form-group">
                <label for="end_time">Время окончания</label>
                <input type="time" id="end_time" name="end_time" value="<?= h($form['end_time']) ?>" required>
            </div>

            <div class="form-actions">
                <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Сохранить' : 'Добавить' ?></button>
                <a class="btn" href="schedule.php?doctor_id=<?= $doctorId ?>">Отмена</a>
            </div>
        </form>
    </div>
</body>
</html>
