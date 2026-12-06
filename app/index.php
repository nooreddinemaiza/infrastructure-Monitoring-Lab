<?php

declare(strict_types=1);

// Database configuration
$config = [
    'host'     => getenv('DB_HOST') ?: 'db',
    'database' => getenv('DB_NAME') ?: 'appdb',
    'username' => getenv('DB_USER') ?: 'appuser',
    'password' => getenv('DB_PASSWORD') ?: '',
    'charset'  => 'utf8mb4',
];

// PDO connection
try {
    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        $config['host'],
        $config['database'],
        $config['charset']
    );

    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

} catch (PDOException $e) {
    exit('Database connection failed: ' . htmlspecialchars($e->getMessage()));
}

// HTML escaping helper
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$message = '';
$error = '';

// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {
        $action = $_POST['action'] ?? '';

        switch ($action) {

            // Create user
            case 'create':
                $stmt = $pdo->prepare(
                    'INSERT INTO users (name, email, role)
                     VALUES (:name, :email, :role)'
                );

                $stmt->execute([
                    'name'  => trim($_POST['name'] ?? ''),
                    'email' => trim($_POST['email'] ?? ''),
                    'role'  => $_POST['role'] ?? 'user',
                ]);

                $message = 'User created successfully.';
                break;

            // Update user
            case 'update':
                $stmt = $pdo->prepare(
                    'UPDATE users
                     SET name = :name, email = :email, role = :role
                     WHERE id = :id'
                );

                $stmt->execute([
                    'name'  => trim($_POST['name'] ?? ''),
                    'email' => trim($_POST['email'] ?? ''),
                    'role'  => $_POST['role'] ?? 'user',
                    'id'    => (int) ($_POST['id'] ?? 0),
                ]);

                $message = 'User updated successfully.';
                break;

            // Delete user
            case 'delete':
                $stmt = $pdo->prepare(
                    'DELETE FROM users WHERE id = :id'
                );

                $stmt->execute([
                    'id' => (int) ($_POST['id'] ?? 0),
                ]);

                $message = 'User deleted successfully.';
                break;
        }

    } catch (PDOException $e) {
        $error = 'Database error: ' . $e->getMessage();
    }

    // Post/Redirect/Get
    if ($message !== '') {
        header('Location: index.php?success=' . urlencode($message));
        exit;
    }
}

// Fetch users
$stmt = $pdo->query(
    'SELECT id, name, email, role, created_at
     FROM users
     ORDER BY id DESC'
);

$users = $stmt->fetchAll();

$message = $_GET['success'] ?? '';

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PDO MySQL Test</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 950px;
            margin: 40px auto;
            padding: 20px;
            background: #f4f4f4;
        }

        h1, h2 { color: #222; }

        form {
            margin-bottom: 20px;
        }

        input, select, button {
            padding: 10px;
            margin: 5px 0;
        }

        input, select {
            border: 1px solid #ccc;
            border-radius: 4px;
        }

        button {
            cursor: pointer;
            border: 0;
            border-radius: 4px;
            background: #2563eb;
            color: white;
        }

        button.delete {
            background: #dc2626;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
        }

        th, td {
            padding: 12px;
            border: 1px solid #ddd;
            text-align: left;
        }

        th { background: #e5e7eb; }

        .success { color: green; }
        .error { color: red; }

        .inline-form { display: inline; }
    </style>
</head>

<body>

    <h1>PDO + MySQL Test</h1>

    <?php if ($message): ?>
        <p class="success"><?= e($message) ?></p>
    <?php endif; ?>

    <?php if ($error): ?>
        <p class="error"><?= e($error) ?></p>
    <?php endif; ?>

    <h2>Add User</h2>

    <form method="POST">
        <input type="hidden" name="action" value="create">

        <input type="text" name="name" placeholder="Full name" required>

        <input type="email" name="email" placeholder="Email address" required>

        <select name="role">
            <option value="user">User</option>
            <option value="admin">Admin</option>
        </select>

        <button type="submit">Create User</button>
    </form>

    <h2>Users (<?= count($users) ?>)</h2>

    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Name</th>
                <th>Email</th>
                <th>Role</th>
                <th>Created At</th>
                <th>Actions</th>
            </tr>
        </thead>

        <tbody>
            <?php foreach ($users as $user): ?>
                <tr>
                    <td><?= e($user['id']) ?></td>
                    <td><?= e($user['name']) ?></td>
                    <td><?= e($user['email']) ?></td>
                    <td><?= e($user['role']) ?></td>
                    <td><?= e($user['created_at']) ?></td>
                    <td>
                        <form method="POST" class="inline-form">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= e($user['id']) ?>">

                            <button type="submit" class="delete"
                                onclick="return confirm('Delete this user?')">
                                Delete
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

</body>
</html>
