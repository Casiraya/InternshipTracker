<?php
// 🚨 TEMPORARY DEBUGGING (Helps catch file permission errors)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once '../config/db_connect.php';

// Ensure the user is logged in before allowing them to do anything
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'intern') {
    header("Location: ../views/auth/login.php");
    exit();
}

$intern_id = $_SESSION['user_id'];

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action'])) {
    
    // ==========================================
    // 1. JOURNAL SUBMISSION LOGIC
    // ==========================================
    if ($_POST['action'] == 'submit_journal') {
        $title = trim($_POST['title']);
        $content = trim($_POST['content']);
        // 🌟 NEW: Capture the feelings input
        $feelings = trim($_POST['feelings']); 
        $challenges = trim($_POST['challenges']);
        $today = date('Y-m-d');

        try {
            // 🌟 NEW: Added feelings to the INSERT query
            $sql = "INSERT INTO DailyJournals (user_id, journal_date, title, content, challenges, feelings) VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$intern_id, $today, $title, $content, $challenges, $feelings]);

            header("Location: ../views/intern/daily_journal.php?success=1");
            exit();
        } catch(PDOException $e) {
            die("Error saving journal: " . $e->getMessage());
        }
    }
    
    // ==========================================
    // 2. CLOCK IN LOGIC
    // ==========================================
    elseif ($_POST['action'] == 'clock_in') {
        try {
            // Check if they already have an open log for today to prevent double clock-ins
            $check_sql = "SELECT id FROM AttendanceLogs WHERE user_id = ? AND DATE(clock_in_time) = CURDATE() AND clock_out_time IS NULL";
            $check_stmt = $pdo->prepare($check_sql);
            $check_stmt->execute([$intern_id]);

            if ($check_stmt->rowCount() == 0) {
                // Insert a new record with the current server time
                $insert_sql = "INSERT INTO AttendanceLogs (user_id, clock_in_time) VALUES (?, NOW())";
                $insert_stmt = $pdo->prepare($insert_sql);
                $insert_stmt->execute([$intern_id]);
            }
            
            header("Location: ../views/intern/intern_dashboard.php?success=clocked_in");
            exit();

        } catch(PDOException $e) {
            die("Error clocking in: " . $e->getMessage());
        }
    }

    // ==========================================
    // 3. CLOCK OUT LOGIC
    // ==========================================
    elseif ($_POST['action'] == 'clock_out') {
        $log_id = $_POST['log_id'];

        try {
            // Update the existing record with the clock out time
            $update_sql = "UPDATE AttendanceLogs SET clock_out_time = NOW() WHERE id = ? AND user_id = ?";
            $update_stmt = $pdo->prepare($update_sql);
            $update_stmt->execute([$log_id, $intern_id]);

            header("Location: ../views/intern/intern_dashboard.php?success=clocked_out");
            exit();

        } catch(PDOException $e) {
            die("Error clocking out: " . $e->getMessage());
        }
    }

    // ==========================================
    // 4. START TASK
    // ==========================================
    elseif ($_POST['action'] == 'start_task') {
        $task_id = $_POST['task_id'];
        
        try {
            $sql = "UPDATE Tasks SET status = 'ongoing' WHERE id = ? AND intern_id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$task_id, $intern_id]);
            
            header("Location: ../views/intern/my_tasks.php?success=Task started successfully!");
            exit();
        } catch(PDOException $e) {
            die("Error starting task: " . $e->getMessage());
        }
    }

    // ==========================================
    // 5. UPLOAD & SUBMIT TASK FILE
    // ==========================================
    elseif ($_POST['action'] == 'submit_task_file') {
        $task_id = $_POST['task_id'];
        
        // Check if a file was actually uploaded without errors
        if (isset($_FILES['task_file']) && $_FILES['task_file']['error'] == 0) {
            
            // Path to the uploads directory relative to this controller file
            $upload_dir = '../uploads/tasks/'; 
            
            // Create the directory if it doesn't exist yet
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }

            // Create a unique file name using the intern's ID and a timestamp
            $file_extension = pathinfo($_FILES["task_file"]["name"], PATHINFO_EXTENSION);
            $new_file_name = "task_" . $task_id . "_intern_" . $intern_id . "_" . time() . "." . $file_extension;
            $target_file = $upload_dir . $new_file_name;

            // Move the file from the server's temp folder to our designated uploads folder
            if (move_uploaded_file($_FILES["task_file"]["tmp_name"], $target_file)) {
                
                try {
                    // Update the task to 'submitted' AND save the file name
                    $sql = "UPDATE Tasks SET status = 'submitted', file_path = ? WHERE id = ? AND intern_id = ?";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([$new_file_name, $task_id, $intern_id]);

                    header("Location: ../views/intern/my_tasks.php?success=File successfully submitted for grading!");
                    exit();
                } catch(PDOException $e) {
                    die("Database Error saving file path: " . $e->getMessage());
                }

            } else {
                header("Location: ../views/intern/my_tasks.php?error=Error moving the uploaded file. Check folder permissions.");
                exit();
            }
        } else {
            header("Location: ../views/intern/my_tasks.php?error=No file uploaded or an upload error occurred.");
            exit();
        }
    }

    // 🌟 ==========================================
    // 6. UPDATE INTERN PROFILE
    // ========================================== 🌟
    elseif ($_POST['action'] == 'update_profile') {
        $first_name = trim($_POST['first_name']);
        $last_name = trim($_POST['last_name']);
        $bio = trim($_POST['bio']);
        
        // Fetch current profile pic to keep it if they don't upload a new one
        $stmt = $pdo->prepare("SELECT profile_picture FROM Users WHERE id = ?");
        $stmt->execute([$intern_id]);
        $current_pic = $stmt->fetchColumn();
        $final_pic_name = $current_pic;

        // Ensure upload directory exists
        $upload_dir = '../uploads/profiles/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        // Handle File Upload
        if (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] === UPLOAD_ERR_OK) {
            $file_tmp = $_FILES['profile_pic']['tmp_name'];
            $file_name = $_FILES['profile_pic']['name'];
            $file_size = $_FILES['profile_pic']['size'];
            
            // Validate extension
            $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png'];
            
            if (!in_array($ext, $allowed)) {
                header("Location: ../views/intern/internprofile.php?error=Invalid file type. Only JPG and PNG allowed.");
                exit();
            }
            
            if ($file_size > 2097152) { // 2MB Limit
                header("Location: ../views/intern/internprofile.php?error=File is too large. Max 2MB.");
                exit();
            }

            // Generate unique name and move file
            $new_file_name = "user_" . $intern_id . "_" . time() . "." . $ext;
            if (move_uploaded_file($file_tmp, $upload_dir . $new_file_name)) {
                $final_pic_name = $new_file_name;
                
                // Delete old profile picture to save space if it exists
                if ($current_pic && file_exists($upload_dir . $current_pic)) {
                    unlink($upload_dir . $current_pic);
                }
            } else {
                header("Location: ../views/intern/internprofile.php?error=Failed to upload image. Check permissions.");
                exit();
            }
        }

        // Update Database
        try {
            $sql = "UPDATE Users SET first_name = ?, last_name = ?, bio = ?, profile_picture = ? WHERE id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$first_name, $last_name, $bio, $final_pic_name, $intern_id]);

            // Update Session Variables so changes reflect immediately across the dashboard
            $_SESSION['first_name'] = $first_name;
            $_SESSION['last_name'] = $last_name;

            header("Location: ../views/intern/internprofile.php?success=Profile updated successfully!");
            exit();
        } catch(PDOException $e) {
            header("Location: ../views/intern/internprofile.php?error=Database error: " . urlencode($e->getMessage()));
            exit();
        }
    }

} else {
    die("ERROR: Invalid Request.");
}
?>