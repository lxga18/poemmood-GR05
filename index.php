<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

$group = isset($_GET['group']) ? $_GET['group'] : 'GR05';

$db = require __DIR__ . '/config.php';
$conn = new mysqli($db['host'], $db['user'], $db['pass'], $db['dbname']);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$members = [];

$sql = "SELECT user_id, user_name, matric_no
        FROM user_profile
        WHERE group_no = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $group);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $members[] = $row;
}

$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Senarai Ahli Kumpulan | <?php echo htmlspecialchars($group); ?></title>

    <style>
        body {
            background: #0f0f0f;
            color: white;
            font-family: Arial, sans-serif;
            padding: 40px;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #333;
            padding-bottom: 25px;
            margin-bottom: 40px;
        }

        h1 {
            font-size: 38px;
        }

        .group-box {
            border: 1px solid #00d2ff;
            padding: 12px 28px;
            font-size: 28px;
            border-radius: 6px;
            font-weight: bold;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: #151515;
            border: 1px solid #333;
            border-radius: 12px;
            overflow: hidden;
        }

        th, td {
            padding: 22px 30px;
            border-bottom: 1px solid #333;
            text-align: left;
            font-size: 20px;
        }

        th {
            color: #00d2ff;
            background: #181818;
            letter-spacing: 1px;
        }

        .matrix-code {
            color: #00d2ff;
            font-weight: bold;
            font-family: monospace;
        }

        .button-area {
            margin-top: 35px;
            display: flex;
            gap: 15px;
        }

        .btn-back,
        .btn-view {
            display: inline-block;
            color: white;
            padding: 14px 28px;
            text-decoration: none;
            border-radius: 8px;
            font-weight: bold;
        }

        .btn-back {
            background: #555;
        }

        .btn-view {
            background: #00d2ff;
            color: #000;
        }

        .btn-back:hover {
            background: #666;
        }

        .btn-view:hover {
            background: #00a8cc;
        }
    </style>
</head>

<body>

<div class="header">
    <h1>SENARAI AHLI KUMPULAN</h1>
    <div class="group-box">GROUP: <?php echo htmlspecialchars($group); ?></div>
</div>

<table>
    <thead>
        <tr>
            <th style="width:80px;">BIL</th>
            <th>NAMA PENUH</th>
            <th style="width:300px;">NO. MATRIK</th>
        </tr>
    </thead>

    <tbody>
        <?php if (empty($members)): ?>
            <tr>
                <td colspan="3" style="text-align:center; color:red;">
                    No members found.
                </td>
            </tr>
        <?php else: ?>
            <?php foreach ($members as $index => $row): ?>
                <tr>
                    <td><?php echo $index + 1; ?></td>

                    <td style="text-transform: uppercase;">
                        <?php echo htmlspecialchars($row['user_name']); ?>
                    </td>

                    <td class="matrix-code">
                        <?php echo htmlspecialchars($row['matric_no']); ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>

<div class="button-area">
        <a href="https://bitp3353.utem.edu.my/2026/all/dashboard.php?group=<?php echo urlencode($group); ?>"
       class="btn-back">
       BACK TO DASHBOARD
    </a>

    <a href="metadata_dashboard.php?group=<?php echo urlencode($group); ?>" class="btn-view">
        VIEW PROJECT
    </a>
</div>

</body>
</html>