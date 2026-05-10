<?php
// 1. START SESSION & SECURITY CHECK
session_start();

// If they are not logged in, OR if they are an intern, kick them out!
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

// 2. CONNECT TO DATABASE & RUN ABSENCE CHECKER
require_once '../../config/db_connect.php';
require_once '../../controllers/AbsenceChecker.php';

calculateRecentAbsences($pdo);

$admin_name = $_SESSION['first_name'];

try {
    // --- FETCH DASHBOARD STATISTICS ---
    $intern_stmt = $pdo->query("SELECT COUNT(*) FROM Users WHERE role = 'intern'");
    $total_interns = $intern_stmt->fetchColumn();

    $task_stmt = $pdo->query("SELECT COUNT(*) FROM Tasks WHERE status = 'submitted'");
    $tasks_to_review = $task_stmt->fetchColumn();

    $roster_sql = "
        SELECT u.first_name, u.last_name, a.clock_in_time 
        FROM Users u
        JOIN AttendanceLogs a ON u.id = a.user_id
        WHERE a.clock_out_time IS NULL AND DATE(a.clock_in_time) = CURDATE()
    ";
    $roster_stmt = $pdo->query($roster_sql);
    $active_interns = $roster_stmt->fetchAll(PDO::FETCH_ASSOC);
    $active_count = count($active_interns);

    $today_logs_sql = "
        SELECT u.first_name, u.last_name, a.clock_in_time, a.clock_out_time 
        FROM Users u
        JOIN AttendanceLogs a ON u.id = a.user_id
        WHERE DATE(a.clock_in_time) = CURDATE()
        ORDER BY a.clock_in_time DESC
    ";
    $today_logs_stmt = $pdo->query($today_logs_sql);
    $today_logs = $today_logs_stmt->fetchAll(PDO::FETCH_ASSOC);

    $metrics_sql = "
        SELECT 
            u.id, u.first_name, u.last_name,
            (SELECT COUNT(*) FROM Absences a WHERE a.user_id = u.id) as total_absences,
            (SELECT COUNT(*) FROM Tasks t WHERE t.intern_id = u.id AND t.status IN ('submitted', 'completed')) as tasks_submitted,
            (SELECT COUNT(*) FROM Tasks t WHERE t.intern_id = u.id AND t.deadline < CURDATE() AND t.status IN ('pending', 'ongoing')) as missed_tasks,
            (SELECT COUNT(*) FROM DailyJournals j WHERE j.user_id = u.id) as journals_uploaded
        FROM Users u
        WHERE u.role = 'intern'
        ORDER BY u.first_name ASC
    ";
    $metrics_stmt = $pdo->query($metrics_sql);
    $intern_metrics = $metrics_stmt->fetchAll(PDO::FETCH_ASSOC);

    $all_interns_stmt = $pdo->query("SELECT id, first_name, last_name FROM Users WHERE role = 'intern' ORDER BY first_name ASC");
    $all_interns = $all_interns_stmt->fetchAll(PDO::FETCH_ASSOC);

    // 🌟 NEW: AJAX LISTENER FOR HISTORICAL SEARCH
    if (isset($_GET['search_date']) && isset($_GET['intern_id'])) {
        $search_date = $_GET['search_date'];
        $search_intern = $_GET['intern_id'];

        $search_sql = "
            SELECT a.clock_in_time, a.clock_out_time 
            FROM AttendanceLogs a
            WHERE a.user_id = ? AND DATE(a.clock_in_time) = ?
            ORDER BY a.clock_in_time ASC
        ";
        $search_stmt = $pdo->prepare($search_sql);
        $search_stmt->execute([$search_intern, $search_date]);
        $search_results = $search_stmt->fetchAll(PDO::FETCH_ASSOC);

        // If this is a silent AJAX request, ONLY output the results table HTML and then STOP the script!
        if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
            echo '<div style="background: white; border: 1px solid #e9ecef; border-radius: 8px; padding: 20px; border-left: 5px solid #3498db; animation: fadeIn 0.3s ease;">';
            echo '<h3 style="margin-bottom: 15px; color: #2c3e50;">Results for ' . date('F j, Y', strtotime($search_date)) . '</h3>';
            
            if (empty($search_results)) {
                echo '<p style="color: #e74c3c; font-weight: bold;">No attendance records found for this intern on this date.</p>';
            } else {
                echo '<table class="roster-table"><thead><tr><th>Clock In Time</th><th>Clock Out Time</th><th>Total Shift Duration</th></tr></thead><tbody>';
                foreach ($search_results as $record) {
                    echo '<tr>';
                    echo '<td style="color: #2ecc71; font-weight: bold;">' . date('h:i A', strtotime($record['clock_in_time'])) . '</td>';
                    
                    echo '<td style="color: #e74c3c; font-weight: bold;">';
                    if ($record['clock_out_time']) {
                        echo date('h:i A', strtotime($record['clock_out_time'])); 
                    } else {
                        echo '<span style="color: #f39c12; font-style: italic;">Missed Clock Out</span>';
                    }
                    echo '</td>';
                    
                    echo '<td style="color: #34495e; font-weight: bold;">';
                    if ($record['clock_out_time']) {
                        $in = new DateTime($record['clock_in_time']);
                        $out = new DateTime($record['clock_out_time']);
                        echo $in->diff($out)->format('%h hr %i min');
                    } else {
                        echo '--';
                    }
                    echo '</td></tr>';
                }
                echo '</tbody></table>';
            }
            echo '</div>';
            exit(); // This completely stops PHP from loading the rest of the dashboard!
        }
    }

} catch(PDOException $e) {
    die("Database Error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard | Internship Tracker</title>
    <link rel="stylesheet" href="../../assets/css/admindashboard.css?v=<?php echo time(); ?>">
    <style>
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
    </style>
</head>
<body>

    <div class="dashboard-container">
        
        <header class="admin-header">
            <div class="header-brand">
                <h1>Admin Portal - Welcome, <?php echo htmlspecialchars($admin_name); ?></h1>
            </div>
            <nav class="top-nav">
                <a href="admin_dashboard.php" class="active">Dashboard</a>
                <a href="manage_interns.php">Manage Interns</a>
                <a href="manage_tasks.php">Manage Tasks</a>
                <a href="review_journals.php">Review Journals</a>
            </nav>
            <div class="header-actions">
                <a href="../../controllers/AuthController.php?action=logout" class="logout-btn">Log Out</a>
            </div>
        </header>

        <main>
            <section class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon active-icon">🏃</div>
                    <div class="stat-info">
                        <h3>Active Now</h3>
                        <p class="stat-number"><?php echo $active_count; ?></p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon task-icon">📋</div>
                    <div class="stat-info">
                        <h3>Pending Reviews</h3>
                        <p class="stat-number"><?php echo $tasks_to_review; ?></p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon users-icon">👥</div>
                    <div class="stat-info">
                        <h3>Total Interns</h3>
                        <p class="stat-number"><?php echo $total_interns; ?></p>
                    </div>
                </div>
            </section>

            <section class="dashboard-card full-width" style="margin-bottom: 30px;">
                <h2>Live Attendance Roster</h2>
                <?php if (empty($active_interns)): ?>
                    <div class="empty-state"><p>No interns are currently clocked in.</p></div>
                <?php else: ?>
                    <table class="roster-table">
                        <thead><tr><th>Intern Name</th><th>Time Clocked In</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php foreach ($active_interns as $intern): ?>
                                <tr>
                                    <td class="intern-name"><?php echo htmlspecialchars($intern['first_name'] . ' ' . $intern['last_name']); ?></td>
                                    <td><?php echo date('h:i A', strtotime($intern['clock_in_time'])); ?></td>
                                    <td><span class="status-badge status-in">Clocked In</span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <section class="dashboard-card full-width" style="margin-bottom: 30px;">
                <h2>Today's Time Logs</h2>
                <?php if (empty($today_logs)): ?>
                    <div class="empty-state"><p>No attendance records for today yet.</p></div>
                <?php else: ?>
                    <table class="roster-table">
                        <thead><tr><th>Intern Name</th><th>Clock In Time</th><th>Clock Out Time</th><th>Shift Status</th></tr></thead>
                        <tbody>
                            <?php foreach ($today_logs as $log): ?>
                                <tr>
                                    <td class="intern-name"><?php echo htmlspecialchars($log['first_name'] . ' ' . $log['last_name']); ?></td>
                                    <td style="color: #2ecc71; font-weight: bold;"><?php echo date('h:i A', strtotime($log['clock_in_time'])); ?></td>
                                    <td style="color: #e74c3c; font-weight: bold;">
                                        <?php echo $log['clock_out_time'] ? date('h:i A', strtotime($log['clock_out_time'])) : '<span style="color: #95a5a6; font-style: italic;">--</span>'; ?>
                                    </td>
                                    <td>
                                        <?php if ($log['clock_out_time']): ?>
                                            <span style="background-color: #ecf0f1; color: #7f8c8d; padding: 4px 10px; border-radius: 4px; font-size: 0.85rem; font-weight: bold;">Completed</span>
                                        <?php else: ?>
                                            <span style="background-color: #e0f7fa; color: #0097a7; padding: 4px 10px; border-radius: 4px; font-size: 0.85rem; font-weight: bold;">Active</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <section class="dashboard-card full-width" style="margin-bottom: 30px; background-color: #f8f9fa; border: 1px solid #dfe4ea;">
                <h2>Historical Calendar Search</h2>
                <p style="color: #7f8c8d; margin-bottom: 15px;">Filter by intern and select a date from the calendar to view past shift records.</p>
                
                <form id="history-search-form" style="display: flex; gap: 15px; align-items: flex-end; flex-wrap: wrap; margin-bottom: 20px;">
                    <div style="flex: 1; min-width: 200px;">
                        <label style="display: block; font-weight: bold; margin-bottom: 8px; color: #2c3e50;">Select Intern</label>
                        <select name="intern_id" id="search_intern_id" required style="width: 100%; padding: 10px; border: 1px solid #bdc3c7; border-radius: 6px; font-size: 1rem;">
                            <option value="">-- Choose an Intern --</option>
                            <?php foreach($all_interns as $intern): ?>
                                <option value="<?php echo $intern['id']; ?>">
                                    <?php echo htmlspecialchars($intern['first_name'] . ' ' . $intern['last_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div style="flex: 1; min-width: 200px;">
                        <label style="display: block; font-weight: bold; margin-bottom: 8px; color: #2c3e50;">Select Calendar Date</label>
                        <input type="date" name="search_date" id="search_date" required style="width: 100%; padding: 10px; border: 1px solid #bdc3c7; border-radius: 6px; font-size: 1rem;">
                    </div>
                    <div>
                        <button type="submit" id="search-btn" style="background-color: #0a7e1f; color: white; padding: 11px 20px; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 1rem; transition: 0.2s;">
                            🔍 Search Records
                        </button>
                        <button type="button" onclick="clearSearch()" style="background-color: #ecf0f1; color: #7f8c8d; padding: 11px 20px; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; display: inline-block; margin-left: 10px; font-size: 1rem; transition: 0.2s;">
                            Clear Filter
                        </button>
                    </div>
                </form>

                <div id="search-results-container"></div>
            </section>

            <section class="dashboard-card full-width">
                <h2>Intern Performance Overview</h2>
                <?php if (empty($intern_metrics)): ?>
                    <div class="empty-state"><p>No interns found in the system.</p></div>
                <?php else: ?>
                    <table class="roster-table">
                        <thead><tr><th>Intern Name</th><th>Absences</th><th>Missed Tasks</th><th>Tasks Submitted</th><th>Journals Uploaded</th></tr></thead>
                        <tbody>
                            <?php foreach ($intern_metrics as $metric): ?>
                                <tr>
                                    <td class="intern-name"><?php echo htmlspecialchars($metric['first_name'] . ' ' . $metric['last_name']); ?></td>
                                    <td style="font-weight: bold; color: <?php echo $metric['total_absences'] > 0 ? '#e74c3c' : '#2ecc71'; ?>;"><?php echo $metric['total_absences']; ?></td>
                                    <td style="font-weight: bold; color: <?php echo $metric['missed_tasks'] > 0 ? '#e74c3c' : '#2ecc71'; ?>;"><?php echo $metric['missed_tasks']; ?></td>
                                    <td style="font-weight: bold; color: #3498db;"><?php echo $metric['tasks_submitted']; ?></td>
                                    <td style="font-weight: bold; color: #9b59b6;"><?php echo $metric['journals_uploaded']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

        </main>
    </div>

    <script>
        // Intercept the form submission
        document.getElementById('history-search-form').addEventListener('submit', function(e) {
            e.preventDefault(); // This line right here stops the page from refreshing!

            const internId = document.getElementById('search_intern_id').value;
            const searchDate = document.getElementById('search_date').value;
            const resultsContainer = document.getElementById('search-results-container');
            const searchBtn = document.getElementById('search-btn');

            // Show a quick loading state
            searchBtn.innerText = "⏳ Searching...";
            resultsContainer.innerHTML = '<p style="color: #7f8c8d; font-style: italic; margin-top: 15px;">Pulling records from database...</p>';

            // Fetch the data from THIS SAME PAGE, but with &ajax=1 tagged onto the end
            fetch(`admin_dashboard.php?intern_id=${internId}&search_date=${searchDate}&ajax=1`)
                .then(response => response.text())
                .then(html => {
                    resultsContainer.innerHTML = html; // Inject the results!
                    searchBtn.innerText = "🔍 Search Records"; // Reset button
                })
                .catch(error => {
                    resultsContainer.innerHTML = '<p style="color: #e74c3c; font-weight: bold;">Error loading records. Please check your connection.</p>';
                    searchBtn.innerText = "🔍 Search Records";
                });
        });

        // Function to clear the form instantly without refreshing
        function clearSearch() {
            document.getElementById('search_intern_id').value = '';
            document.getElementById('search_date').value = '';
            document.getElementById('search-results-container').innerHTML = ''; // Wipe the results
        }
    </script>
</body>
</html>