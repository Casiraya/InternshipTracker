<?php
session_start();

// Security Check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'intern') {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../../config/db_connect.php';
$intern_id = $_SESSION['user_id'];

// 🌟 Fetch user details (name and profile pic) from DB for the sidebar
try {
    $stmt = $pdo->prepare("SELECT first_name, last_name, profile_picture FROM Users WHERE id = ?");
    $stmt->execute([$intern_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    // Safely grab first and last name, defaulting to session if DB is empty
    $first_name = !empty($user['first_name']) ? $user['first_name'] : ($_SESSION['first_name'] ?? 'Intern');
    $last_name = !empty($user['last_name']) ? $user['last_name'] : ($_SESSION['last_name'] ?? '');
    $profile_pic = $user['profile_picture'] ?? null;

    // Combine for full name display
    $full_name = trim($first_name . ' ' . $last_name);
    
    // Get initials for the user profile avatar fallback
    $initials = strtoupper(substr($first_name, 0, 1) . substr($last_name, 0, 1));

} catch(PDOException $e) {
    // Fallbacks just in case the database connection hiccups
    $first_name = $_SESSION['first_name'] ?? 'Intern';
    $last_name = $_SESSION['last_name'] ?? '';
    $full_name = trim($first_name . ' ' . $last_name);
    $initials = strtoupper(substr($first_name, 0, 1) . substr($last_name, 0, 1));
    $profile_pic = null;
}

try {
    // 1. Check if the intern is currently clocked in today
    $log_stmt = $pdo->prepare("SELECT id, clock_in_time FROM AttendanceLogs WHERE user_id = ? AND DATE(clock_in_time) = CURDATE() AND clock_out_time IS NULL");
    $log_stmt->execute([$intern_id]);
    $active_log = $log_stmt->fetch(PDO::FETCH_ASSOC);

    // 2. Fetch the intern's specific weekly schedule
    $sched_stmt = $pdo->prepare("SELECT * FROM Schedules WHERE user_id = ?");
    $sched_stmt->execute([$intern_id]);
    $schedule = $sched_stmt->fetch(PDO::FETCH_ASSOC);

    // 3. Fetch Intern's Assigned Group
    $group_stmt = $pdo->prepare("
        SELECT ig.id, ig.group_name 
        FROM InternGroups ig 
        JOIN GroupMembers gm ON ig.id = gm.group_id 
        WHERE gm.intern_id = ? 
        LIMIT 1
    ");
    $group_stmt->execute([$intern_id]);
    $my_group = $group_stmt->fetch(PDO::FETCH_ASSOC);

    // 4. If they have a group, fetch all their group mates!
    $group_members = [];
    if ($my_group) {
        $members_stmt = $pdo->prepare("
            SELECT u.id, u.first_name, u.last_name 
            FROM Users u 
            JOIN GroupMembers gm ON u.id = gm.intern_id 
            WHERE gm.group_id = ? 
            ORDER BY u.first_name ASC
        ");
        $members_stmt->execute([$my_group['id']]);
        $group_members = $members_stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // 🌟 5. KPI CALCULATIONS (Merged directly into dashboard) 🌟
    
    // A. Hours Calculation
    $target_hours = 400; // Default fallback
    if ($schedule && isset($schedule['total_hours'])) {
        $target_hours = $schedule['total_hours'];
    }

    $hours_sql = "SELECT SUM(TIMESTAMPDIFF(MINUTE, clock_in_time, clock_out_time)) as total_minutes 
                  FROM AttendanceLogs 
                  WHERE user_id = ? AND clock_out_time IS NOT NULL";
    $stmt = $pdo->prepare($hours_sql);
    $stmt->execute([$intern_id]);
    $time_data = $stmt->fetch();
    
    $total_minutes = $time_data['total_minutes'] ? $time_data['total_minutes'] : 0;
    $total_hours_worked = round($total_minutes / 60, 1);
    
    if ($target_hours > 0) {
        $hours_percentage = min(100, round(($total_hours_worked / $target_hours) * 100));
    } else {
        $hours_percentage = 0;
    }

    // B. Tasks Calculation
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
    // Silently continue if tables don't exist yet to prevent crashing
    $my_group = null;
    $group_members = [];
    $total_hours_worked = 0;
    $hours_percentage = 0;
    $total_tasks = 0;
    $completed_tasks = 0;
    $task_percentage = 0;
    $target_hours = 400;
}

// --- HELPER FUNCTION: Formats shift specifically for the dashed boxes ---
function formatShiftForIntern($shiftString) {
    if (!$shiftString || $shiftString === 'Off') {
        return '<div class="time">No schedule set</div>';
    }
    
    $shifts = explode(',', $shiftString);
    $html = '<div class="time active-time">';
    foreach ($shifts as $shift) {
        if (strpos($shift, '-') !== false) {
            list($start, $end) = explode('-', $shift);
            $start12 = date("g:i A", strtotime(trim($start)));
            $end12 = date("g:i A", strtotime(trim($end)));
            $html .= "<span>$start12 - $end12</span><br>";
        }
    }
    $html .= '</div>';
    return $html;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Intern Dashboard | Internship Tracker</title>
    <link rel="stylesheet" href="../../assets/css/interndashboard.css?v=<?php echo time(); ?>">
</head>
<body>

    <div class="dashboard-container">
        
        <aside class="sidebar">
            <div class="sidebar-logo">
                InternTrack
            </div>
            
            <div class="nav-section-title">Intern</div>
            <nav class="sidebar-nav">
                <a href="intern_dashboard.php" class="active">My Dashboard</a>
                <a href="daily_journal.php">Daily Journal</a>
                <a href="my_tasks.php">My Tasks</a>
                <a href="internprofile.php">My Profile</a>
            </nav>

            <div class="sidebar-footer">
                <div class="user-profile">
                    <!-- 🌟 DYNAMIC AVATAR DISPLAY 🌟 -->
                    <?php if($profile_pic): ?>
                        <img src="../../uploads/profiles/<?php echo htmlspecialchars($profile_pic); ?>" alt="Avatar" class="user-avatar" style="width: 32px; height: 32px; border-radius: 50%; object-fit: cover;">
                    <?php else: ?>
                        <div class="user-avatar"><?php echo $initials; ?></div>
                    <?php endif; ?>
                    
                    <div class="user-info">
                        <!-- 🌟 UPDATED: Showing full name in sidebar 🌟 -->
                        <div class="name"><?php echo htmlspecialchars($full_name); ?></div>
                        <div class="role">Intern · Batch 2026</div>
                    </div>
                </div>
                <a href="../../controllers/AuthController.php?action=logout" class="logout-btn">Log Out</a>
            </div>
        </aside>

        <main class="main-content">
            
            <div class="greeting-section">
                <!-- Using just first name for the greeting makes it more conversational -->
                <h2>Good morning, <?php echo htmlspecialchars($first_name); ?>!</h2>
                <p>Welcome to your internship tracking portal.</p>
            </div>

            <?php if(isset($_GET['success'])): ?>
                <div class="alert alert-success">
                    <?php 
                        if($_GET['success'] == 'clocked_in') echo "Successfully clocked in! Have a great shift.";
                        elseif($_GET['success'] == 'clocked_out') echo "Successfully clocked out! Great work today.";
                        else echo htmlspecialchars($_GET['success']); 
                    ?>
                </div>
            <?php endif; ?>

            <div class="dashboard-grid">
                
                <div class="card center-content">
                    <div class="card-title" style="margin-bottom: 15px;">Today's Attendance</div>
                    
                    <?php if ($active_log): ?>
                        <div class="status-badge in">Clocked In</div>
                        <div class="clock-display" id="live-clock">00:00:00</div>
                        
                        <form action="../../controllers/InternController.php" method="POST">
                            <input type="hidden" name="action" value="clock_out">
                            <input type="hidden" name="log_id" value="<?php echo $active_log['id']; ?>">
                            <button type="submit" class="btn-primary out">Clock Out</button>
                        </form>
                    <?php else: ?>
                        <div class="status-badge out">Clocked Out</div>
                        <div class="clock-display" id="live-clock">00:00:00</div>
                        
                        <form action="../../controllers/InternController.php" method="POST">
                            <input type="hidden" name="action" value="clock_in">
                            <button type="submit" class="btn-primary">Clock In</button>
                        </form>
                    <?php endif; ?>
                </div>

                <div class="card">
                    <div class="card-title" style="text-align: left;">My Weekly Schedule</div>

                    <div class="schedule-grid">
                        <div class="schedule-box">
                            <div class="day">MON</div>
                            <?php echo formatShiftForIntern($schedule['mon'] ?? null); ?>
                        </div>
                        <div class="schedule-box">
                            <div class="day">TUE</div>
                            <?php echo formatShiftForIntern($schedule['tue'] ?? null); ?>
                        </div>
                        <div class="schedule-box">
                            <div class="day">WED</div>
                            <?php echo formatShiftForIntern($schedule['wed'] ?? null); ?>
                        </div>
                        <div class="schedule-box">
                            <div class="day">THU</div>
                            <?php echo formatShiftForIntern($schedule['thu'] ?? null); ?>
                        </div>
                        <div class="schedule-box">
                            <div class="day">FRI</div>
                            <?php echo formatShiftForIntern($schedule['fri'] ?? null); ?>
                        </div>
                        <div class="schedule-box">
                            <div class="day">SAT</div>
                            <?php echo formatShiftForIntern($schedule['sat'] ?? null); ?>
                        </div>
                        <div class="schedule-box">
                            <div class="day">SUN</div>
                            <?php echo formatShiftForIntern($schedule['sun'] ?? null); ?>
                        </div>
                    </div>
                </div>

                <!-- 🌟 KPI HOURS CARD 🌟 -->
                <div class="card">
                    <div class="card-title" style="text-align: left; margin-bottom: 15px;">Hours Requirement</div>
                    <div style="font-size: 2.2rem; font-weight: 800; color: #0f172a; margin-bottom: 15px; line-height: 1;">
                        <?php echo $total_hours_worked; ?> 
                        <span style="font-size: 1rem; color: #64748b; font-weight: 600;">/ <?php echo $target_hours; ?> hrs</span>
                    </div>
                    <div style="background-color: #e2e8f0; border-radius: 8px; height: 10px; width: 100%; overflow: hidden; margin-bottom: 10px;">
                        <div style="background-color: #10b981; height: 100%; width: <?php echo $hours_percentage; ?>%; border-radius: 8px; transition: width 1s ease-in-out;"></div>
                    </div>
                    <div style="font-size: 0.85rem; color: #64748b; font-weight: 600;">
                        <?php echo $hours_percentage; ?>% Completed
                    </div>
                </div>

                <!-- 🌟 KPI TASKS CARD 🌟 -->
                <div class="card">
                    <div class="card-title" style="text-align: left; margin-bottom: 15px;">Task Adherence</div>
                    <div style="font-size: 2.2rem; font-weight: 800; color: #0f172a; margin-bottom: 15px; line-height: 1;">
                        <?php echo $completed_tasks; ?> 
                        <span style="font-size: 1rem; color: #64748b; font-weight: 600;">/ <?php echo $total_tasks; ?> tasks</span>
                    </div>
                    <div style="background-color: #e2e8f0; border-radius: 8px; height: 10px; width: 100%; overflow: hidden; margin-bottom: 10px;">
                        <div style="background-color: #3b82f6; height: 100%; width: <?php echo $task_percentage; ?>%; border-radius: 8px; transition: width 1s ease-in-out;"></div>
                    </div>
                    <div style="font-size: 0.85rem; color: #64748b; font-weight: 600;">
                        <?php echo $task_percentage; ?>% Completed
                    </div>
                </div>

                <div class="card" style="grid-column: 1 / -1;">
                    <div class="card-title" style="text-align: left; margin-bottom: 15px;">
                        <?php if ($my_group): ?>
                            Team Assignment: <span style="color: #059669;"><?php echo htmlspecialchars($my_group['group_name']); ?></span>
                        <?php else: ?>
                            Team Assignment
                        <?php endif; ?>
                    </div>

                    <?php if (!$my_group): ?>
                        <p style="color: #64748b; font-style: italic; font-size: 0.95rem;">You are not assigned to any specific groups yet.</p>
                    <?php else: ?>
                        <div style="display: flex; flex-wrap: wrap; gap: 15px;">
                            <?php foreach ($group_members as $member): ?>
                                <?php 
                                    $mem_initials = strtoupper(substr($member['first_name'], 0, 1) . substr($member['last_name'], 0, 1)); 
                                    // Highlight the current user in the list
                                    $is_me = ($member['id'] == $intern_id);
                                ?>
                                <div style="background: <?php echo $is_me ? '#dcfce7' : '#f1f5f9'; ?>; padding: 10px 15px; border-radius: 8px; display: flex; align-items: center; gap: 12px; border: 1px solid <?php echo $is_me ? '#bbf7d0' : '#e2e8f0'; ?>;">
                                    <div class="user-avatar" style="width: 32px; height: 32px; font-size: 0.75rem; background-color: <?php echo $is_me ? '#10b981' : '#cbd5e1'; ?>; color: <?php echo $is_me ? 'white' : '#475569'; ?>; border-radius: 50%; display: flex; justify-content: center; align-items: center; font-weight: bold;">
                                        <?php echo $mem_initials; ?>
                                    </div>
                                    <span style="font-weight: 600; font-size: 0.95rem; color: #1e293b;">
                                        <?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?>
                                        <?php if($is_me) echo '<span style="color: #059669; font-size: 0.8rem; margin-left: 5px;">(You)</span>'; ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </main>
    </div>

    <script>
        function updateClock() {
            const now = new Date();
            let hours = now.getHours();
            let minutes = now.getMinutes();
            let seconds = now.getSeconds();
            
            hours = hours < 10 ? '0' + hours : hours;
            minutes = minutes < 10 ? '0' + minutes : minutes;
            seconds = seconds < 10 ? '0' + seconds : seconds;
            
            document.getElementById('live-clock').innerText = hours + ':' + minutes + ':' + seconds;
        }
        setInterval(updateClock, 1000);
        updateClock(); 
    </script>
</body>
</html>