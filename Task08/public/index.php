<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';

$pdo = getDb();

$doctorsStmt = $pdo->prepare(
    'SELECT d.id, d.full_name, d.phone, d.salary_percent, d.hire_date, d.dismissal_date, d.status,
            s.name AS specialization_name
     FROM doctors d
     INNER JOIN specializations s ON s.id = d.specialization_id
     ORDER BY d.full_name, d.id'
);
$doctorsStmt->execute();
$doctors = $doctorsStmt->fetchAll();

$flash = isset($_GET['msg']) ? trim((string) $_GET['msg']) : '';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Стоматологическая клиника — Врачи</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <h1>Врачи стоматологической клиники</h1>

        <nav class="nav">
            <a href="index.php">Врачи</a>
            <a href="doctor_form.php">Добавить врача</a>
            <a href="appointment_form.php">Предварительная запись</a>
            <a href="appointments.php">Список записей</a>
        </nav>

        <?php if ($flash === 'created'): ?>
            <div class="alert alert-success">Врач успешно добавлен.</div>
        <?php elseif ($flash === 'updated'): ?>
            <div class="alert alert-success">Данные врача обновлены.</div>
        <?php elseif ($flash === 'deleted'): ?>
            <div class="alert alert-success">Запись о враче удалена.</div>
        <?php elseif ($flash === 'dismissed'): ?>
            <div class="alert alert-info">Врач переведён в статус «Уволен». История работы сохранена.</div>
        <?php endif; ?>

        <?php if (count($doctors) === 0): ?>
            <p class="empty">В базе данных пока нет ни одного врача.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th class="num">ID</th>
                        <th>ФИО</th>
                        <th>Специализация</th>
                        <th>Телефон</th>
                        <th class="num">Ставка, %</th>
                        <th>Статус</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($doctors as $doctor): ?>
                        <?php $docId = (int) $doctor['id']; ?>
                        <tr>
                            <td class="num"><?= $docId ?></td>
                            <td><?= h($doctor['full_name']) ?></td>
                            <td><?= h($doctor['specialization_name']) ?></td>
                            <td><?= h($doctor['phone']) ?></td>
                            <td class="num"><?= number_format((float) $doctor['salary_percent'], 1, '.', '') ?></td>
                            <td>
                                <?php if ($doctor['status'] === 'active'): ?>
                                    <span class="badge badge-active">Работает</span>
                                <?php else: ?>
                                    <span class="badge badge-dismissed">Уволен (<?= h($doctor['dismissal_date']) ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="actions">
                                    <a class="btn" href="doctor_form.php?id=<?= $docId ?>">Редактировать</a>
                                    <a class="btn btn-danger" href="doctor_delete.php?id=<?= $docId ?>">Удалить</a>
                                    <a class="btn" href="schedule.php?doctor_id=<?= $docId ?>">График</a>
                                    <a class="btn" href="procedures.php?doctor_id=<?= $docId ?>">Оказанные услуги</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <div class="actions">
            <a class="btn btn-primary" href="doctor_form.php">Добавить</a>
        </div>
    </div>
</body>
</html>
