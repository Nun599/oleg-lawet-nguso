<?php
session_start();
require_once '../../config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../login.php');
    exit;
}

// Get all notifications for the user
$user_id = $_SESSION['user_id'];
$notifications = getRecords("
    SELECT * FROM notifications 
    WHERE user_id = '$user_id' 
    ORDER BY created_at DESC 
    LIMIT 50
");

// Mark all as read
$update = "UPDATE notifications SET is_read = 1 WHERE user_id = '$user_id' AND is_read = 0";
executeQuery($update);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - EGRADEPRO</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background: #f4f6f9;
        }
        
        .container {
            max-width: 800px;
            margin: 30px auto;
            padding: 20px;
        }
        
        .header {
            background: #1565c0;
            color: white;
            padding: 20px;
            border-radius: 10px 10px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .header h1 {
            font-size: 24px;
        }
        
        .header a {
            color: white;
            text-decoration: none;
            background: rgba(255,255,255,0.2);
            padding: 8px 15px;
            border-radius: 5px;
        }
        
        .header a:hover {
            background: rgba(255,255,255,0.3);
        }
        
        .notification-list {
            background: white;
            border-radius: 0 0 10px 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .notification-item {
            padding: 15px 20px;
            border-bottom: 1px solid #eee;
            display: flex;
            align-items: center;
            gap: 15px;
            transition: background 0.3s;
        }
        
        .notification-item:hover {
            background: #f8f9fa;
        }
        
        .notification-item:last-child {
            border-bottom: none;
        }
        
        .notification-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            flex-shrink: 0;
        }
        
        .icon-approved {
            background: #d4edda;
            color: #155724;
        }
        
        .icon-rejected {
            background: #f8d7da;
            color: #721c24;
        }
        
        .icon-info {
            background: #cce5ff;
            color: #004085;
        }
        
        .notification-content {
            flex: 1;
        }
        
        .notification-title {
            font-weight: 600;
            color: #333;
            margin-bottom: 3px;
        }
        
        .notification-message {
            color: #666;
            font-size: 14px;
        }
        
        .notification-time {
            color: #999;
            font-size: 12px;
            white-space: nowrap;
        }
        
        .notification-item.unread {
            background: #f0f7ff;
            border-left: 4px solid #1565c0;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #999;
        }
        
        .empty-state .icon {
            font-size: 50px;
            margin-bottom: 15px;
        }
        
        .empty-state h3 {
            color: #333;
            margin-bottom: 5px;
        }
        
        .back-btn {
            display: inline-block;
            margin: 20px 0;
            padding: 10px 20px;
            background: #1565c0;
            color: white;
            text-decoration: none;
            border-radius: 5px;
        }
        
        .back-btn:hover {
            background: #0d47a1;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🔔 Notifications</h1>
            <a href="../../index.php">← Back to Dashboard</a>
        </div>
        
        <div class="notification-list">
            <?php if (empty($notifications)): ?>
                <div class="empty-state">
                    <div class="icon">🔕</div>
                    <h3>No Notifications</h3>
                    <p>You have no notifications at the moment.</p>
                </div>
            <?php else: ?>
                <?php foreach ($notifications as $notif): ?>
                    <?php $notif_link = !empty($notif['link']) ? '../../' . ltrim($notif['link'], '/') : null; ?>
                    <?php if ($notif_link): ?><a href="<?= htmlspecialchars($notif_link) ?>" style="text-decoration:none;color:inherit;display:block"><?php endif; ?>
                    <div class="notification-item <?= $notif['is_read'] == 0 ? 'unread' : '' ?>">
                        <div class="notification-icon 
                            <?= strpos($notif['type'], 'Approved') !== false ? 'icon-approved' : '' ?>
                            <?= strpos($notif['type'], 'Rejected') !== false ? 'icon-rejected' : '' ?>
                            <?= $notif['type'] === 'info' ? 'icon-info' : '' ?>
                        ">
                            <?= strpos($notif['type'], 'Approved') !== false ? '✅' : '' ?>
                            <?= strpos($notif['type'], 'Rejected') !== false ? '❌' : '' ?>
                            <?= $notif['type'] === 'info' ? 'ℹ️' : '' ?>
                        </div>
                        <div class="notification-content">
                            <div class="notification-title"><?= htmlspecialchars($notif['title']) ?></div>
                            <div class="notification-message"><?= htmlspecialchars($notif['message']) ?></div>
                        </div>
                        <div class="notification-time">
                            <?= date('M d, Y g:i A', strtotime($notif['created_at'])) ?>
                        </div>
                    </div>
                    <?php if ($notif_link): ?></a><?php endif; ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        
        <a href="../../index.php" class="back-btn">← Back to Dashboard</a>
    </div>
</body>
</html>