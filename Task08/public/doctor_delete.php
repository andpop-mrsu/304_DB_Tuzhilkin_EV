<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';

$pdo = getDb();

$rawId = $_GET['id'] ?? $_POST['id'] ?? '';
if (!ctype_digit((string) $rawId)) {
    redirect('index.php');
}

$doctorId = (int) $rawId;

$stmt = $pdo->prepare(
    'SELECT d.*, s.name AS specialization_name
     FROM doctors d
     INNER JOIN specializations s ON s.id = d.specialization_id
     WHERE d.id = :id'
);
$stmt->execute([':id' => $doctorId]);
$doctor = $stmt->fetch();

if (!$doctor) {
    redirect('index.php');
}

$appCountStmt = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE doctor_id = :id');
$appCountStmt->execute([':id' => $doctorId]);
$appointmentsCount = (int) $appCountStmt->fetchColumn();

$procCountStmt = $pdo->prepare('SELECT COUNT(*) FROM completed_procedures WHERE doctor_id = :id');
$procCountStmt->execute([':id' => $doctorId]);
$proceduresCount = (int) $procCountStmt->fetchColumn();

$hasHistory = ($appointmentsCount > 0 || $proceduresCount > 0);
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'delete');

    if ($action === 'dismiss') {
        $dismissalDate = max((string) $doctor['hire_date'], date('Y-m-d'));
        $updateStmt = $pdo->prepare(
            "UPDATE doctors SET status = 'dismissed', dismissal_date = :dismissal_date WHERE id = :id"
        );
        $updateStmt->execute([
            ':dismissal_date' => $dismissalDate,
            ':id' => $doctorId,
        ]);
        redirect('index.php?msg=dismissed');
    }

    try {
        $deleteStmt = $pdo->prepare('DELETE FROM doctors WHERE id = :id');
        $deleteStmt->execute([':id' => $doctorId]);
        redirect('index.php?msg=deleted');
    } catch (PDOException $e) {
        $error = 'Невозможно удалить врача, так как с ним связаны записи в истории клиники.';
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Удаление врача</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <h1>Удаление записи о враче</h1>

        <nav class="nav">
            <a href="index.php">Врачи</a>
            <a href="appointment_form.php">Предварительная запись</a>
            <a href="appointments.php">Список записей</a>
        </nav>

        <?php if ($error !== null): ?>
            <div class="alert alert-error"><?= h($error) ?></div>
        <?php endif; ?>

        <div class="summary">
            <strong><?= h($doctor['full_name']) ?></strong><br>
            Специализация: <?= h($doctor['specialization_name']) ?><br>
            Телефон: <?= h($doctor['phone']) ?><br>
            Связанных записей на приём: <?= $appointmentsCount ?><br>
            Выполненных процедур: <?= $proceduresCount ?>
        </div>

        <?php if ($hasHistory): ?>
            <div class="alert alert-info">
                По спецификации клиники история работы врача должна сохраняться в базе данных.
                Удалить запись физически нельзя, пока есть связанные записи на приём или оказанные услуги.
                <?php if ($doctor['status'] === 'active'): ?>
                    Вы можете перевести врача в статус «Уволен».
                <?php endif; ?>
            </div>

            <div class="form-actions">
                <?php if ($doctor['status'] === 'active'): ?>
                    <form method="post" action="doctor_delete.php?id=<?= $doctorId ?>">
                        <input type="hidden" name="id" value="<?= $doctorId ?>">
                        <input type="hidden" name="action" value="dismiss">
                        <button class="btn btn-warning" type="submit">Уволить (сохранить историю)</button>
                    </form>
                <?php endif; ?>
                <a class="btn" href="index.php">Назад к списку</a>
            </div>
        <?php else: ?>
            <p>Вы действительно хотите удалить этого врача из базы данных?</p>
            <form class="form-actions" method="post" action="doctor_delete.php?id=<?= $doctorId ?>">
                <input type="hidden" name="id" value="<?= $doctorId ?>">
                <input type="hidden" name="action" value="delete">
                <button class="btn btn-danger" type="submit">Подтвердить удаление</button>
                <a class="btn" href="index.php">Отмена</a>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
