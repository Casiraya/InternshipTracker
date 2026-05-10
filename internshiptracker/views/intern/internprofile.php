<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'intern') {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../../config/db_connect.php';
$intern_id = $_SESSION['user_id'];

// 🌟 AUTO-SETUP: Add bio and profile_picture columns if they don't exist
try {
    $pdo->exec("ALTER TABLE Users ADD COLUMN bio TEXT NULL AFTER email");
    $pdo->exec("ALTER TABLE Users ADD COLUMN profile_picture VARCHAR(255) NULL AFTER bio");
} catch (PDOException $e) {
    // Columns likely already exist, silently ignore
}

// Fetch current user data
try {
    $stmt = $pdo->prepare("SELECT first_name, last_name, email, bio, profile_picture FROM Users WHERE id = ?");
    $stmt->execute([$intern_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    // Set fallback values
    $first_name = $user['first_name'] ?? $_SESSION['first_name'];
    $last_name = $user['last_name'] ?? $_SESSION['last_name'];
    $bio = $user['bio'] ?? '';
    $profile_pic = $user['profile_picture'] ?? null;
    $email = $user['email'] ?? '';

    $intern_name = $first_name . ' ' . $last_name;
    $initials = strtoupper(substr($first_name, 0, 1) . substr($last_name, 0, 1));

} catch(PDOException $e) {
    die("Error fetching profile: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Profile | Internship Tracker</title>
    <link rel="stylesheet" href="../../assets/css/interndashboard.css?v=<?php echo time(); ?>">
    <style>
        .profile-header {
            display: flex;
            align-items: center;
            gap: 25px;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid #f1f5f9;
        }
        
        /* 🌟 MODERN AVATAR UPLOAD STYLES 🌟 */
        .avatar-upload-wrapper {
            position: relative;
            width: 110px;
            height: 110px;
            border-radius: 50%;
            overflow: hidden;
            cursor: pointer;
            border: 4px solid #dcfce7;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }
        .profile-avatar-large {
            width: 100%;
            height: 100%;
            background-color: #10b981;
            color: white;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 2.5rem;
            font-weight: bold;
            object-fit: cover;
        }
        .avatar-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            color: white;
            opacity: 0;
            transition: opacity 0.2s ease;
        }
        .avatar-upload-wrapper:hover .avatar-overlay {
            opacity: 1;
        }
        
        /* Form Styles */
        .form-group { margin-bottom: 20px; }
        .form-group label {
            display: block;
            font-weight: 600;
            color: #334155;
            margin-bottom: 8px;
        }
        .form-group input[type="text"],
        .form-group input[type="email"],
        .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-family: inherit;
            font-size: 0.95rem;
            transition: all 0.2s;
        }
        .form-group input:focus, .form-group textarea:focus {
            outline: none;
            border-color: #10b981;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.15);
        }
        .btn-primary {
            background-color: #059669;
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .btn-primary:hover {
            background-color: #047857;
            transform: translateY(-1px);
        }
        .btn-secondary {
            background-color: #f1f5f9;
            color: #334155;
            border: 1px solid #cbd5e1;
            padding: 8px 16px;
            border-radius: 6px;
            font-weight: 600;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .btn-secondary:hover {
            background-color: #e2e8f0;
            border-color: #94a3b8;
        }
    </style>
</head>
<body>

    <div class="dashboard-container">
        
        <aside class="sidebar">
            <div class="sidebar-logo">InternTrack</div>
            <div class="nav-section-title">Intern</div>
            <nav class="sidebar-nav">
                <a href="intern_dashboard.php">My Dashboard</a>
                <a href="daily_journal.php">Daily Journal</a>
                <a href="my_tasks.php">My Tasks</a>
                <a href="internprofile.php" class="active">My Profile</a>
            </nav>

            <div class="sidebar-footer">
                <div class="user-profile">
                    <?php if($profile_pic): ?>
                        <img src="../../uploads/profiles/<?php echo htmlspecialchars($profile_pic); ?>" alt="Avatar" class="user-avatar" style="width: 32px; height: 32px; border-radius: 50%; object-fit: cover;">
                    <?php else: ?>
                        <div class="user-avatar"><?php echo $initials; ?></div>
                    <?php endif; ?>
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
                <h2>My Profile</h2>
                <p>Manage your personal information and biography.</p>
            </div>

            <?php if(isset($_GET['success'])): ?>
                <div style="background-color: #dcfce7; color: #16a34a; border: 1px solid #bbf7d0; padding: 15px; border-radius: 8px; margin-bottom: 25px; font-weight: 600;">
                    ✓ <?php echo htmlspecialchars($_GET['success']); ?>
                </div>
            <?php endif; ?>

            <?php if(isset($_GET['error'])): ?>
                <div style="background-color: #fef2f2; color: #dc2626; border: 1px solid #fca5a5; padding: 15px; border-radius: 8px; margin-bottom: 25px; font-weight: 600;">
                    ⚠ <?php echo htmlspecialchars($_GET['error']); ?>
                </div>
            <?php endif; ?>

            <div class="card">
                <form action="../../controllers/InternController.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="update_profile">

                    <div class="profile-header">
                        
                        <!-- 🌟 INTERACTIVE AVATAR UPLOAD 🌟 -->
                        <label for="profileUpload" class="avatar-upload-wrapper" title="Click to change profile picture">
                            <?php if($profile_pic): ?>
                                <img id="avatarPreview" src="../../uploads/profiles/<?php echo htmlspecialchars($profile_pic); ?>" alt="Profile Picture" class="profile-avatar-large">
                            <?php else: ?>
                                <div id="avatarPreview" class="profile-avatar-large"><?php echo $initials; ?></div>
                            <?php endif; ?>
                            
                            <div class="avatar-overlay">
                                <span style="font-size: 1.5rem;">📷</span>
                                <span style="font-size: 0.7rem; margin-top: 5px;">Upload</span>
                            </div>
                        </label>
                        
                        <!-- Hidden File Input -->
                        <input type="file" id="profileUpload" name="profile_pic" accept="image/png, image/jpeg, image/jpg" style="display: none;" onchange="previewAvatar(event)">
                        
                        <div>
                            <!-- 🌟 REPLACED "Profile Picture" WITH INTERN'S NAME 🌟 -->
                            <h3 style="margin: 0 0 5px 0; color: #0f172a; font-size: 1.4rem;"><?php echo htmlspecialchars($intern_name); ?></h3>
                            <p style="font-size: 0.85rem; color: #64748b; margin-bottom: 12px;">Update profile picture (JPG, PNG. Max size: 2MB).</p>
                            <button type="button" class="btn-secondary" onclick="document.getElementById('profileUpload').click()">Browse Files</button>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                        <div class="form-group">
                            <label>First Name</label>
                            <input type="text" name="first_name" value="<?php echo htmlspecialchars($first_name); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Last Name</label>
                            <input type="text" name="last_name" value="<?php echo htmlspecialchars($last_name); ?>" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Email Address</label>
                        <input type="email" value="<?php echo htmlspecialchars($email); ?>" disabled style="background-color: #f1f5f9; cursor: not-allowed;" title="Contact Admin to change email">
                    </div>

                    <div class="form-group">
                        <label>Biography / About Me</label>
                        <textarea name="bio" rows="5" placeholder="Tell us a little about your skills, goals, and hobbies..."><?php echo htmlspecialchars($bio); ?></textarea>
                    </div>

                    <div style="text-align: right;">
                        <button type="submit" class="btn-primary">Save Changes</button>
                    </div>
                </form>
            </div>
            
        </main>
    </div>

    <!-- 🌟 JAVASCRIPT FOR INSTANT IMAGE PREVIEW 🌟 -->
    <script>
        function previewAvatar(event) {
            const reader = new FileReader();
            
            reader.onload = function() {
                const output = document.getElementById('avatarPreview');
                
                // If the user previously had initials (a div), we need to replace it with an image tag
                if (output.tagName === 'DIV') {
                    const img = document.createElement('img');
                    img.id = 'avatarPreview';
                    img.className = 'profile-avatar-large';
                    img.src = reader.result;
                    output.parentNode.replaceChild(img, output);
                } else {
                    // If it's already an image, just change the source
                    output.src = reader.result;
                }
            };
            
            if (event.target.files[0]) {
                reader.readAsDataURL(event.target.files[0]);
            }
        }
    </script>
</body>
</html>