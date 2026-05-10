<?php
session_start();

// Security Check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../../config/db_connect.php';
$admin_name = $_SESSION['first_name'];

// 🌟 AUTO-SETUP: Add total_hours column to Schedules if it doesn't exist
try {
    $pdo->exec("ALTER TABLE Schedules ADD COLUMN total_hours INT DEFAULT 400");
} catch(PDOException $e) {
    // Silently ignore if the column already exists
}

// --- HELPER FUNCTION: Renders existing shifts back into HTML time inputs ---
function renderShifts($day_key, $sched_data) {
    if (!$sched_data || empty($sched_data[$day_key]) || $sched_data[$day_key] === 'Off') {
        return ''; // No shifts
    }
    
    $html = '';
    $shifts = explode(',', $sched_data[$day_key]);
    foreach ($shifts as $shift) {
        if (strpos($shift, '-') !== false) {
            list($start, $end) = explode('-', $shift);
            $html .= '
            <div class="shift-row">
                <input type="time" name="'.$day_key.'_start[]" value="'.$start.'" required>
                <span style="color:#7f8c8d; font-weight:bold;">to</span>
                <input type="time" name="'.$day_key.'_end[]" value="'.$end.'" required>
                <button type="button" class="btn-remove-shift" onclick="this.parentElement.remove()">X</button>
            </div>';
        }
    }
    return $html;
}

try {
    // 1. Fetch all registered interns for the directory table
    $stmt = $pdo->query("SELECT id, first_name, last_name, id_number, email FROM Users WHERE role = 'intern' ORDER BY last_name ASC");
    $interns = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. Check if the Admin selected an intern to edit their schedule
    $editing_intern = null;
    $edit_id = null;
    $edit_sched = null;
    
    if (isset($_GET['edit'])) {
        $edit_id = $_GET['edit'];
        $edit_stmt = $pdo->prepare("SELECT first_name, last_name FROM Users WHERE id = ? AND role = 'intern'");
        $edit_stmt->execute([$edit_id]);
        $editing_intern = $edit_stmt->fetch(PDO::FETCH_ASSOC);

        // Fetch their existing schedule to pre-fill the dynamic boxes
        $sched_stmt = $pdo->prepare("SELECT * FROM Schedules WHERE user_id = ?");
        $sched_stmt->execute([$edit_id]);
        $edit_sched = $sched_stmt->fetch(PDO::FETCH_ASSOC);
    }

} catch(PDOException $e) {
    die("Database Error: " . $e->getMessage());
}

// Array of days used for generating the dynamic schedule forms
$days = [
    'mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 
    'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday'
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Interns | Admin Portal</title>
    
    <link rel="stylesheet" href="../../assets/css/admindashboard.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="../../assets/css/adminmanageintern.css?v=<?php echo time(); ?>">
</head>
<body>

    <div class="dashboard-container">
        
        <header class="admin-header">
            <div class="header-brand">
                <h1>Admin Portal - Welcome, <?php echo htmlspecialchars($admin_name); ?></h1>
            </div>
            
            <nav class="top-nav">
                <a href="admin_dashboard.php">Dashboard</a>
                <a href="manage_interns.php" class="active">Manage Interns</a>
                <a href="manage_tasks.php">Manage Tasks</a>
                <a href="review_journals.php">Review Journals</a>
            </nav>

            <div class="header-actions">
                <a href="../../controllers/AuthController.php?action=logout" class="logout-btn">Log Out</a>
            </div>
        </header>

        <?php if(isset($_GET['success'])): ?>
            <div style="background-color: #2ecc71; color: white; padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: bold; text-align: center;">
                <?php echo htmlspecialchars($_GET['success']); ?>
            </div>
        <?php endif; ?>

        <main class="manage-grid">
            
            <section class="dashboard-card">
                
                <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #ecf0f1; padding-bottom: 15px; margin-bottom: 20px;">
                    <h2 style="border: none; margin: 0; padding: 0;">Intern Directory</h2>
                    <a href="manage_interns.php?bulk_edit=true" style="background-color: #0a802a; color: white; padding: 8px 14px; border-radius: 6px; text-decoration: none; font-size: 0.85rem; font-weight: bold; transition: 0.2s;">
                        Set All Schedules
                    </a>
                </div>
                
                <?php if (empty($interns)): ?>
                    <div class="empty-state">
                        <p>No interns have registered yet.</p>
                    </div>
                <?php else: ?>
                    <table class="roster-table">
                        <thead>
                            <tr>
                                <th>ID Number</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($interns as $intern): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($intern['id_number']); ?></td>
                                    <td class="intern-name"><?php echo htmlspecialchars($intern['first_name'] . ' ' . $intern['last_name']); ?></td>
                                    <td><?php echo htmlspecialchars($intern['email']); ?></td>
                                    <td>
                                        <a href="manage_interns.php?edit=<?php echo $intern['id']; ?>" class="action-btn">Edit Schedule</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <section class="dashboard-card">
                
                <?php if (isset($_GET['bulk_edit'])): ?>
                    <h2>Set All Schedules</h2>
                    <p style="margin-bottom: 20px; color: #08821e;">
                        <strong>Warning:</strong> Applying this will overwrite the schedules for <strong>every single intern</strong> in the system!
                    </p>
                    
                    <form action="../../controllers/AdminController.php" method="POST" class="schedule-form" onsubmit="return validateScheduleConflicts(event)">
                        <input type="hidden" name="action" value="bulk_update_schedule">

                        <div style="background: #fff3cd; padding: 15px; border-radius: 8px; border: 1px solid #ffe4b5; margin-bottom: 20px;">
                            <label style="display: block; font-weight: bold; color: #b45309; margin-bottom: 8px;">Total Required Hours</label>
                            <input type="number" name="total_hours" min="1" value="400" required style="width: 100%; padding: 10px; border-radius: 6px; border: 1px solid #fcd34d; font-size: 1rem;">
                        </div>

                        <?php foreach($days as $key => $name): ?>
                            <div class="day-group">
                                <div class="day-header">
                                    <label><?php echo $name; ?></label>
                                    <button type="button" class="btn-add-shift" onclick="addShift('<?php echo $key; ?>')">+ Add Time</button>
                                </div>
                                <div id="shifts-<?php echo $key; ?>">
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <button type="submit" style="background-color: #089e24; color: white;">Apply To ALL Interns</button>
                    </form>

                <?php elseif ($editing_intern): ?>
                    <h2>Set Schedule</h2>
                    <p style="margin-bottom: 20px; color: #7f8c8d;">
                        Assigning shifts for: <strong style="color: #2c3e50;"><?php echo htmlspecialchars($editing_intern['first_name'] . ' ' . $editing_intern['last_name']); ?></strong>
                    </p>
                    
                    <form action="../../controllers/AdminController.php" method="POST" class="schedule-form" onsubmit="return validateScheduleConflicts(event)">
                        <input type="hidden" name="action" value="update_schedule">
                        <input type="hidden" name="intern_id" value="<?php echo $edit_id; ?>">

                        <div style="background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0; margin-bottom: 20px;">
                            <label style="display: block; font-weight: bold; color: #334155; margin-bottom: 8px;">Total Required Hours</label>
                            <input type="number" name="total_hours" min="1" value="<?php echo htmlspecialchars($edit_sched['total_hours'] ?? 400); ?>" required style="width: 100%; padding: 10px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 1rem;">
                        </div>

                        <?php foreach($days as $key => $name): ?>
                            <div class="day-group">
                                <div class="day-header">
                                    <label><?php echo $name; ?></label>
                                    <button type="button" class="btn-add-shift" onclick="addShift('<?php echo $key; ?>')">+ Add Time</button>
                                </div>
                                <div id="shifts-<?php echo $key; ?>">
                                    <?php echo renderShifts($key, $edit_sched); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <button type="submit" style="background-color: #2ecc71; color: white;">Save Schedule</button>
                    </form>
                
                <?php else: ?>
                    <h2 style="border-bottom: none;">Set Schedule</h2>
                    <div class="empty-state" style="padding: 60px 20px;">
                        <span style="font-size: 3rem;">📅</span>
                        <p style="margin-top: 15px;">Select an intern from the directory or click "Set All Schedules" to assign hours.</p>
                    </div>
                <?php endif; ?>
            </section>

        </main>
    </div>

    <script>
        // --- 1. ADD A NEW TIME ROW ---
        function addShift(day) {
            const container = document.getElementById('shifts-' + day);
            const row = document.createElement('div');
            row.className = 'shift-row';
            row.innerHTML = `
                <input type="time" name="${day}_start[]" required>
                <span style="color:#7f8c8d; font-weight:bold;">to</span>
                <input type="time" name="${day}_end[]" required>
                <button type="button" class="btn-remove-shift" onclick="this.parentElement.remove()">X</button>
            `;
            container.appendChild(row);
        }

        // --- 2. VALIDATE OVERLAPS BEFORE SUBMITTING ---
        function validateScheduleConflicts(e) {
            const days = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
            const dayNames = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
            
            for (let d = 0; d < days.length; d++) {
                const day = days[d];
                const starts = document.querySelectorAll(`input[name="${day}_start[]"]`);
                const ends = document.querySelectorAll(`input[name="${day}_end[]"]`);
                
                let periods = [];

                for (let i = 0; i < starts.length; i++) {
                    const s = starts[i].value;
                    const end = ends[i].value;
                    
                    // Logic Check 1: Start must be before End
                    if (s >= end) {
                        alert(`Error on ${dayNames[d]}: The end time must be AFTER the start time.`);
                        return false; // Stops the form submission
                    }
                    periods.push({ start: s, end: end });
                }

                // Logic Check 2: Sort periods chronologically and check for overlaps
                periods.sort((a, b) => a.start.localeCompare(b.start));
                
                for (let i = 0; i < periods.length - 1; i++) {
                    // If the END of period 1 is greater than the START of period 2 = OVERLAP!
                    if (periods[i].end > periods[i+1].start) {
                        alert(`Conflict detected on ${dayNames[d]}: \n${periods[i].start} - ${periods[i].end} overlaps with ${periods[i+1].start} - ${periods[i+1].end}\n\nPlease fix the conflict before saving.`);
                        return false; // Stops the form submission
                    }
                }
            }
            return true; // Math is perfect, allow form to submit to the database!
        }
    </script>
</body>
</html>