<?php
// 🚨 TEMPORARY DEBUGGING
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once '../config/db_connect.php';

// 🌟 IMPORT PHPMAILER CLASSES 🌟
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

// Point these directly to your PHPMailer folder (Option 1 Setup)
require '../PHPMailer/Exception.php';
require '../PHPMailer/PHPMailer.php';
require '../PHPMailer/SMTP.php';

// ==========================================
// HELPER FUNCTION: SEND GMAIL VIA SMTP
// ==========================================
function sendVerificationEmail($toEmail, $otp, $isResend = false) {
    $mail = new PHPMailer(true);

    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        
        // 🔴🔴🔴 ENTER YOUR GMAIL DETAILS HERE 🔴🔴🔴
        $mail->Username   = 'ralphkevin999@gmail.com'; 
        $mail->Password   = 'ltehcrsxaggtwynx'; // <-- NO SPACES!
        // 🔴🔴🔴🔴🔴🔴🔴🔴🔴🔴🔴🔴🔴🔴🔴🔴🔴🔴🔴🔴🔴
        
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        // Recipients
        $mail->setFrom($mail->Username, 'InternTrack Verification');
        $mail->addAddress($toEmail);

        // Content
        $mail->isHTML(true);
        $mail->Subject = $isResend ? 'InternTrack Verification Code (Resent)' : 'InternTrack Verification Code';
        $mail->Body    = "
        <html>
        <body style='font-family: Arial, sans-serif; color: #333;'>
            <h2>Welcome to InternTrack!</h2>
            <p>Your 6-digit verification code is:</p>
            <h1 style='color: #10b981; letter-spacing: 5px;'>{$otp}</h1>
            <p>This code will expire in exactly 5 minutes.</p>
        </body>
        </html>";

        $mail->send();
        return true;
    } catch (Exception $e) {
        // Log the exact error to your PHP error log if it fails
        error_log("Mailer Error: {$mail->ErrorInfo}");
        return $mail->ErrorInfo;
    }
}

// ==========================================
// HANDLE GET REQUESTS (Like clicking a link)
// ==========================================
if ($_SERVER["REQUEST_METHOD"] == "GET" && isset($_GET['action'])) {
    
    // LOG OUT LOGIC
    if ($_GET['action'] == 'logout') {
        session_unset();
        session_destroy();
        header("Location: ../views/auth/login.php?success=You have been successfully logged out.");
        exit();
    }
}

// ==========================================
// HANDLE POST REQUESTS (Like submitting a form/AJAX)
// ==========================================
elseif ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action'])) {
    
    // =================================================================================
    // 1. INIT SIGNUP: Validate inputs, generate OTP, send email, and save to Session
    // =================================================================================
    if ($_POST['action'] == 'init_signup') {
        header('Content-Type: application/json');
        
        $first_name = trim($_POST['first_name']);
        $last_name = trim($_POST['last_name']);
        $id_number = trim($_POST['id_number']); 
        $email = trim($_POST['email']);
        $password = $_POST['password'];

        // Check if email or ID is already in the database
        $check_sql = "SELECT id FROM Users WHERE email = ? OR id_number = ?";
        $check_stmt = $pdo->prepare($check_sql);
        $check_stmt->execute([$email, $id_number]);
        
        if ($check_stmt->rowCount() > 0) {
            echo json_encode(['success' => false, 'error' => 'Email or ID Number is already registered.']);
            exit();
        }

        // Generate a random 6-digit OTP
        $otp = sprintf("%06d", mt_rand(100000, 999999));
        $expires_at = time() + 300; // 5 Minutes from now

        // Store user details and OTP securely in a temporary session
        $_SESSION['temp_signup'] = [
            'first_name' => $first_name,
            'last_name' => $last_name,
            'id_number' => $id_number,
            'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'otp' => $otp,
            'expires_at' => $expires_at
        ];

        // 🌟 SEND ACTUAL EMAIL VIA PHPMAILER 🌟
        $email_status = sendVerificationEmail($email, $otp, false);

        if ($email_status === true) {
            echo json_encode(['success' => true]); 
        } else {
            echo json_encode(['success' => false, 'error' => 'SMTP Error: ' . $email_status]);
        }
        exit();
    }

    // =================================================================================
    // 2. VERIFY OTP: Check code, Create actual user in Database, and Log them in
    // =================================================================================
    elseif ($_POST['action'] == 'verify_otp') {
        header('Content-Type: application/json');
        
        $submitted_otp = trim($_POST['otp']);

        if (!isset($_SESSION['temp_signup'])) {
            echo json_encode(['success' => false, 'error' => 'Session expired. Please refresh the page and sign up again.']);
            exit();
        }

        $temp_user = $_SESSION['temp_signup'];

        // Check Expiration
        if (time() > $temp_user['expires_at']) {
            echo json_encode(['success' => false, 'error' => 'Verification code has expired. Please click Resend.']);
            exit();
        }

        // Check Code Match
        if ($submitted_otp !== $temp_user['otp']) {
            echo json_encode(['success' => false, 'error' => 'Incorrect verification code.']);
            exit();
        }

        // Success! Insert the verified user into the database
        try {
            $insert_sql = "INSERT INTO Users (first_name, last_name, id_number, email, password, role) VALUES (?, ?, ?, ?, ?, 'intern')";
            $stmt = $pdo->prepare($insert_sql);
            $stmt->execute([
                $temp_user['first_name'], 
                $temp_user['last_name'], 
                $temp_user['id_number'],
                $temp_user['email'], 
                $temp_user['password']
            ]);

            $new_user_id = $pdo->lastInsertId();

            // Clear temporary sign up session
            unset($_SESSION['temp_signup']);

            // Set actual Login Session Variables
            $_SESSION['user_id'] = $new_user_id;
            $_SESSION['role'] = 'intern';
            $_SESSION['first_name'] = $temp_user['first_name'];
            $_SESSION['last_name'] = $temp_user['last_name'];

            echo json_encode(['success' => true]);
            exit();

        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'error' => 'Database error during account creation: ' . $e->getMessage()]);
            exit();
        }
    }

    // =================================================================================
    // 3. RESEND OTP: Generate a new code, extend expiration, and resend email
    // =================================================================================
    elseif ($_POST['action'] == 'resend_otp') {
        header('Content-Type: application/json');
        
        if (!isset($_SESSION['temp_signup'])) {
            echo json_encode(['success' => false, 'error' => 'Session lost. Please reload the page.']);
            exit();
        }

        // Generate New OTP and New Expiry
        $new_otp = sprintf("%06d", mt_rand(100000, 999999));
        $_SESSION['temp_signup']['otp'] = $new_otp;
        $_SESSION['temp_signup']['expires_at'] = time() + 300; // Reset 5 minutes

        $email = $_SESSION['temp_signup']['email'];

        // 🌟 SEND ACTUAL EMAIL VIA PHPMAILER 🌟
        $email_status = sendVerificationEmail($email, $new_otp, true);

        if ($email_status === true) {
            echo json_encode(['success' => true]); 
        } else {
            echo json_encode(['success' => false, 'error' => 'SMTP Error: ' . $email_status]);
        }
        exit();
    }

    // =================================================================================
    // 4. LOG IN LOGIC 
    // =================================================================================
    elseif ($_POST['action'] == 'login') {
        $email = trim($_POST['email']);
        $password = $_POST['password'];

        try {
            // 🌟 JUST-IN-TIME ADMIN PROVISIONING
            if ($email === 'admin@gmail.com') {
                $check_admin = $pdo->query("SELECT id FROM Users WHERE role = 'admin'");
                
                if ($check_admin->rowCount() == 0) {
                    $hashed_pw = password_hash('admin123', PASSWORD_DEFAULT);
                    $seed_sql = "INSERT INTO Users (first_name, last_name, id_number, email, password, role) 
                                 VALUES ('Professor', 'Admin', 'ADMIN-001', 'admin@gmail.com', ?, 'admin')";
                    $seed_stmt = $pdo->prepare($seed_sql);
                    $seed_stmt->execute([$hashed_pw]);
                }
            }
            // 🌟 END OF PROVISIONING

            $sql = "SELECT * FROM Users WHERE email = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, $user['password'])) {
                
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['first_name'] = $user['first_name'];
                $_SESSION['last_name'] = $user['last_name'];
                $_SESSION['role'] = $user['role'];

                if ($user['role'] == 'admin') {
                    header("Location: ../views/admin/admin_dashboard.php");
                    exit(); 
                } else {
                    header("Location: ../views/intern/intern_dashboard.php");
                    exit(); 
                }

            } else {
                header("Location: ../views/auth/login.php?error=Invalid email or password.");
                exit();
            }

        } catch(PDOException $e) {
            die("DATABASE ERROR ON LOGIN: " . $e->getMessage());
        }
    }
} else {
    // If someone visits this file directly without submitting anything
    die("ERROR: Invalid Request.");
}
?>