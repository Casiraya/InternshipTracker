<?php
// 🚨 TEMPORARY DEBUGGING (Prevents blank white screens!)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once '../config/db_connect.php';

// Ensure ONLY admins can access this controller
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../views/auth/login.php");
    exit();
}

// 🌟 AUTO-SETUP: Create the Schedules table if it doesn't exist
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS Schedules (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        total_hours INT NOT NULL DEFAULT 400,
        mon VARCHAR(255) DEFAULT 'Off',
        tue VARCHAR(255) DEFAULT 'Off',
        wed VARCHAR(255) DEFAULT 'Off',
        thu VARCHAR(255) DEFAULT 'Off',
        fri VARCHAR(255) DEFAULT 'Off',
        sat VARCHAR(255) DEFAULT 'Off',
        sun VARCHAR(255) DEFAULT 'Off',
        UNIQUE(user_id)
    )");
} catch(PDOException $e) {
    die("Error creating Schedules table: " . $e->getMessage());
}

// ==========================================
// HANDLE FORM SUBMISSIONS
// ==========================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action'])) {

    // 🌟 HELPER: Processes dynamic array inputs into our "08:00-10:00,13:00-15:00" format
    function processDynamicShifts($starts, $ends) {
        if (empty($starts) || empty($ends)) return 'Off';
        $shifts = [];
        for ($i = 0; $i < count($starts); $i++) {
            if (!empty($starts[$i]) && !empty($ends[$i])) {
                $shifts[] = trim($starts[$i]) . '-' . trim($ends[$i]);
            }
        }
        return empty($shifts) ? 'Off' : implode(',', $shifts);
    }
    
    // ==========================================
    // 1. CREATE A NEW INTERN GROUP
    // ==========================================
    if ($_POST['action'] == 'create_group') {
        $group_name = trim($_POST['group_name']);
        $intern_ids = $_POST['group_intern_ids'] ?? [];

        if (empty($group_name) || empty($intern_ids)) {
            die("<h3>ERROR:</h3> <p>You must provide a group name and select at least one intern. Go back and try again.</p>");
        }

        try {
            // Insert the new Group
            $sql = "INSERT INTO InternGroups (group_name) VALUES (?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$group_name]);
            $group_id = $pdo->lastInsertId(); // Get the ID of the group we just made

            // Insert all selected members into GroupMembers
            $member_sql = "INSERT INTO GroupMembers (group_id, intern_id) VALUES (?, ?)";
            $member_stmt = $pdo->prepare($member_sql);
            foreach ($intern_ids as $id) {
                $member_stmt->execute([$group_id, $id]);
            }

            header("Location: ../views/admin/manage_tasks.php?success=Group '" . urlencode($group_name) . "' created successfully!");
            exit();
        } catch(PDOException $e) {
            die("<h3>DATABASE ERROR ON CREATE GROUP:</h3> <p>" . $e->getMessage() . "</p>");
        }
    }

    // ==========================================
    // 2. CREATE A NEW TASK (Updated for Groups & total_hours)
    // ==========================================
    elseif ($_POST['action'] == 'create_task') {
        $title = trim($_POST['title']);
        $deadline = $_POST['deadline'];
        $description = trim($_POST['description']);
        $assign_type = $_POST['assign_type'] ?? 'interns';
        
        $target_interns = [];
        $saved_group_id = null; // Default to null for individual tasks

        try {
            // Check if Admin selected a Group or Specific Interns
            if ($assign_type === 'group') {
                $saved_group_id = $_POST['group_id'] ?? null;
                if (empty($saved_group_id)) die("<h3>ERROR:</h3> <p>You must select a group.</p>");
                
                // Fetch all interns inside this specific group
                $stmt = $pdo->prepare("SELECT intern_id FROM GroupMembers WHERE group_id = ?");
                $stmt->execute([$saved_group_id]);
                $target_interns = $stmt->fetchAll(PDO::FETCH_COLUMN);
                
                if (empty($target_interns)) die("<h3>ERROR:</h3> <p>This group has no members.</p>");
            } else {
                $target_interns = $_POST['intern_ids'] ?? [];
                if (empty($target_interns)) die("<h3>ERROR:</h3> <p>You must select at least one intern.</p>");
            }

            // Loop through the final list of interns and assign the task, saving the group_id!
            $sql = "INSERT INTO Tasks (intern_id, group_id, title, description, deadline, status) VALUES (?, ?, ?, ?, ?, 'pending')";
            $stmt = $pdo->prepare($sql);
            
            foreach ($target_interns as $id) {
                $stmt->execute([$id, $saved_group_id, $title, $description, $deadline]);
            }

            $count = count($target_interns);
            header("Location: ../views/admin/manage_tasks.php?success=Task successfully assigned to " . $count . " intern(s)!");
            exit();
            
        } catch(PDOException $e) {
            die("<h3>DATABASE ERROR ON CREATE TASK:</h3> <p>" . $e->getMessage() . "</p>");
        }
    }

    // ==========================================
    // 3. APPROVE A SUBMITTED TASK
    // ==========================================
    elseif ($_POST['action'] == 'approve_task') {
        $task_id = $_POST['task_id'];
        
        try {
            $sql = "UPDATE Tasks SET status = 'completed' WHERE id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$task_id]);

            header("Location: ../views/admin/manage_tasks.php?success=Task approved and marked as completed!");
            exit();
        } catch(PDOException $e) {
            die("<h3>DATABASE ERROR ON APPROVE TASK:</h3> <p>" . $e->getMessage() . "</p>");
        }
    }

    // ==========================================
    // 4. UPDATE A SINGLE INTERN'S SCHEDULE
    // ==========================================
    elseif ($_POST['action'] == 'update_schedule') {
        $intern_id = $_POST['intern_id'];
        $total_hours = $_POST['total_hours'] ?? 400; // 🌟 NEW: Grab total hours
        
        $mon = processDynamicShifts($_POST['mon_start'] ?? [], $_POST['mon_end'] ?? []);
        $tue = processDynamicShifts($_POST['tue_start'] ?? [], $_POST['tue_end'] ?? []);
        $wed = processDynamicShifts($_POST['wed_start'] ?? [], $_POST['wed_end'] ?? []);
        $thu = processDynamicShifts($_POST['thu_start'] ?? [], $_POST['thu_end'] ?? []);
        $fri = processDynamicShifts($_POST['fri_start'] ?? [], $_POST['fri_end'] ?? []);
        $sat = processDynamicShifts($_POST['sat_start'] ?? [], $_POST['sat_end'] ?? []);
        $sun = processDynamicShifts($_POST['sun_start'] ?? [], $_POST['sun_end'] ?? []);

        try {
            // 🌟 FIXED SQL: Cleanly mapped with total_hours
            $sql = "INSERT INTO Schedules (user_id, total_hours, mon, tue, wed, thu, fri, sat, sun) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) 
                    ON DUPLICATE KEY UPDATE 
                    total_hours=VALUES(total_hours),
                    mon=VALUES(mon), 
                    tue=VALUES(tue), 
                    wed=VALUES(wed), 
                    thu=VALUES(thu), 
                    fri=VALUES(fri), 
                    sat=VALUES(sat), 
                    sun=VALUES(sun)";
            
            $stmt = $pdo->prepare($sql);
            // 🌟 Add $total_hours variable to the execution array
            $stmt->execute([$intern_id, $total_hours, $mon, $tue, $wed, $thu, $fri, $sat, $sun]);

            header("Location: ../views/admin/manage_interns.php?success=Schedule updated successfully!");
            exit();
        } catch(PDOException $e) {
            die("<h3>DATABASE ERROR ON SCHEDULE:</h3> <p>" . $e->getMessage() . "</p>");
        }
    }

    // ==========================================
    // 5. BULK UPDATE ALL INTERNS' SCHEDULES
    // ==========================================
    elseif ($_POST['action'] == 'bulk_update_schedule') {
        $total_hours = $_POST['total_hours'] ?? 400; // 🌟 NEW: Grab total hours

        $mon = processDynamicShifts($_POST['mon_start'] ?? [], $_POST['mon_end'] ?? []);
        $tue = processDynamicShifts($_POST['tue_start'] ?? [], $_POST['tue_end'] ?? []);
        $wed = processDynamicShifts($_POST['wed_start'] ?? [], $_POST['wed_end'] ?? []);
        $thu = processDynamicShifts($_POST['thu_start'] ?? [], $_POST['thu_end'] ?? []);
        $fri = processDynamicShifts($_POST['fri_start'] ?? [], $_POST['fri_end'] ?? []);
        $sat = processDynamicShifts($_POST['sat_start'] ?? [], $_POST['sat_end'] ?? []);
        $sun = processDynamicShifts($_POST['sun_start'] ?? [], $_POST['sun_end'] ?? []);

        try {
            $interns_stmt = $pdo->query("SELECT id FROM Users WHERE role = 'intern'");
            $interns = $interns_stmt->fetchAll(PDO::FETCH_COLUMN);

            // 🌟 FIXED SQL: Cleanly mapped with total_hours
            $sql = "INSERT INTO Schedules (user_id, total_hours, mon, tue, wed, thu, fri, sat, sun) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) 
                    ON DUPLICATE KEY UPDATE 
                    total_hours=VALUES(total_hours),
                    mon=VALUES(mon), 
                    tue=VALUES(tue), 
                    wed=VALUES(wed), 
                    thu=VALUES(thu), 
                    fri=VALUES(fri), 
                    sat=VALUES(sat), 
                    sun=VALUES(sun)";
            $stmt = $pdo->prepare($sql);

            foreach ($interns as $id) {
                // 🌟 Add $total_hours variable to the execution array
                $stmt->execute([$id, $total_hours, $mon, $tue, $wed, $thu, $fri, $sat, $sun]);
            }

            header("Location: ../views/admin/manage_interns.php?success=All intern schedules have been bulk updated!");
            exit();
        } catch(PDOException $e) {
            die("<h3>DATABASE ERROR ON BULK SCHEDULE:</h3> <p>" . $e->getMessage() . "</p>");
        }
    }

} else {
    die("ERROR: Invalid Request or missing Action.");
}
?>