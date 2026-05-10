<!--?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'intern') {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../../config/db_connect.php';
$intern_id = $_SESSION['user_id'];
$intern_name = $_SESSION['first_name'];

// Get initials for the user profile avatar
$initials = strtoupper(substr($intern_name, 0, 2));

// --- KPI CALCULATIONS ---
$target_hours = 400; // Default fallback

try {
    // 🌟 NEW: Fetch the specific total_hours assigned by the admin
    $sched_stmt = $pdo->prepare("SELECT total_hours FROM Schedules WHERE user_id = ?");
    $sched_stmt->execute([$intern_id]);
    $sched_data = $sched_stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($sched_data && isset($sched_data['total_hours'])) {
        $target_hours = $sched_data['total_hours'];
    }

    // 1. Calculate Total Hours Worked (from AttendanceLogs)
    $hours_sql = "SELECT SUM(TIMESTAMPDIFF(MINUTE, clock_in_time, clock_out_time)) as total_minutes 
                  FROM AttendanceLogs 
                  WHERE user_id = ? AND clock_out_time IS NOT NULL";
    $stmt = $pdo->prepare($hours_sql);
    $stmt->execute([$intern_id]);
    $time_data = $stmt->fetch();
    
    $total_minutes = $time_data['total_minutes'] ? $time_data['total_minutes'] : 0;
    $total_hours_worked = round($total_minutes / 60, 1);
    
    // Prevent division by zero if target_hours is accidentally set to 0
    if ($target_hours > 0) {
        $hours_percentage = min(100, round(($total_hours_worked / $target_hours) * 100));
    } else {
        $hours_percentage = 0;
    }

    // 2. Calculate Task Adherence (from Tasks)
    $tasks_sql = "SELECT COUNT(*) as total_tasks, 
                         SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_tasks 
                  FROM Tasks WHERE intern_id = ?";
    $stmt = $pdo->prepare($tasks_sql);
    $stmt->execute([$intern_id]);
    $task_data = $stmt->fetch();
    
    $total_tasks = $task_data['total_tasks'];
    $completed_tasks = $task_data['completed_tasks'] ? $task_data['completed_tasks'] : 0;
    $task_percentage = ($total_tasks > 0) ? round(($completed_tasks / $total_tasks) * 100) : 0;

} catch(PDOException $e) {
    die("Error calculating KPIs: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My KPI Standing | Internship Tracker</title>
    <link rel="stylesheet" href="../../assets/css/mykpi.css?v=<?php echo time(); ?>">
</head>
<body>

    <div class="dashboard-container">
        
        <aside class="sidebar">
            <div class="sidebar-logo">
                InternTrack
            </div>
            
            <div class="nav-section-title">Intern</div>
            <nav class="sidebar-nav">
                <a href="intern_dashboard.php">My Dashboard</a>
                <a href="daily_journal.php">Daily Journal</a>
                <a href="my_tasks.php">My Tasks</a>
                <a href="my_kpi.php" class="active">My KPI</a>
            </nav>

            <div class="sidebar-footer">
                <div class="user-profile">
                    <div class="user-avatar"><?php echo $initials; ?></div>
                    <div class="user-info">
                        <div class="name"><?php echo htmlspecialchars($intern_name); ?></div>
                        <div class="role">Intern · Batch 2026</div>
                    </div>
                </div>
                <a href="../../controllers/AuthController.php?action=logout" class="logout-btn">Log Out</a>
            </div>
        </aside>

        <main class="main-content">
            
            <div class="page-header">
                <h2>My KPI Standing</h2>
                <p>Track your internship progress and task completion.</p>
            </div>

            <div class="kpi-grid">
                
                <div class="kpi-card hours-card">
                    <h3>Hours Requirement</h3>
                    <div class="kpi-stats">
                        <span class="stat-number"><?php echo $total_hours_worked; ?></span>
                        <span class="stat-divider">/</span>
                        <span class="stat-target"><?php echo $target_hours; ?> hrs</span>
                    </div>
                    <div class="progress-bar-container">
                        <div class="progress-bar hours-bar" style="width: <?php echo $hours_percentage; ?>%;"></div>
                    </div>
                    <p><?php echo $hours_percentage; ?>% Completed</p>
                </div>

                <div class="kpi-card tasks-card">
                    <h3>Task Adherence</h3>
                    <div class="kpi-stats">
                        <span class="stat-number"><?php echo $completed_tasks; ?></span>
                        <span class="stat-divider">/</span>
                        <span class="stat-target"><?php echo $total_tasks; ?> tasks</span>
                    </div>
                    <div class="progress-bar-container">
                        <div class="progress-bar task-bar" style="width: <?php echo $task_percentage; ?>%;"></div>
                    </div>
                    <p><?php echo $task_percentage; ?>% Completed</p>
                </div>

            </div>
        </main>
    </div>

</body>
</html>-->