<?php
session_start();

// Security Check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../../config/db_connect.php';
$admin_name = $_SESSION['first_name'];

// Check if a specific intern filter was applied
$filter_id = isset($_GET['intern_id']) ? $_GET['intern_id'] : 'all';

try {
    // 1. Fetch Interns for the Sidebar Filter Menu
    $interns_stmt = $pdo->query("SELECT id, first_name, last_name FROM Users WHERE role = 'intern' ORDER BY first_name ASC");
    $interns = $interns_stmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. Fetch Journals (Adjust query based on filter)
    if ($filter_id === 'all') {
        $sql = "SELECT j.*, u.first_name, u.last_name 
                FROM DailyJournals j 
                JOIN Users u ON j.user_id = u.id 
                ORDER BY j.journal_date DESC, j.id DESC";
        $stmt = $pdo->query($sql);
    } else {
        $sql = "SELECT j.*, u.first_name, u.last_name 
                FROM DailyJournals j 
                JOIN Users u ON j.user_id = u.id 
                WHERE j.user_id = ? 
                ORDER BY j.journal_date DESC, j.id DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$filter_id]);
    }
    
    $journals = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch(PDOException $e) {
    die("Database Error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Review Journals | Admin Portal</title>
    <link rel="stylesheet" href="../../assets/css/admindashboard.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="../../assets/css/adminreviewjournals.css?v=<?php echo time(); ?>">
</head>
<body>

    <div class="dashboard-container">
        
        <header class="admin-header">
            <div class="header-brand">
                <h1>Admin Portal - Welcome, <?php echo htmlspecialchars($admin_name); ?></h1>
            </div>
            <nav class="top-nav">
                <a href="admin_dashboard.php">Dashboard</a>
                <a href="manage_interns.php">Manage Interns</a>
                <a href="manage_tasks.php">Manage Tasks</a>
                <a href="review_journals.php" class="active">Review Journals</a>
            </nav>
            <div class="header-actions">
                <a href="../../controllers/AuthController.php?action=logout" class="logout-btn">Log Out</a>
            </div>
        </header>

        <main class="journal-grid">
            
            <aside class="filter-sidebar">
                <h3>Filter by Intern</h3>
                <ul class="filter-list">
                    <li>
                        <a href="review_journals.php" class="filter-link <?php echo $filter_id === 'all' ? 'active' : ''; ?>">
                            View All Journals
                        </a>
                    </li>
                    <?php foreach($interns as $intern): ?>
                        <li>
                            <a href="review_journals.php?intern_id=<?php echo $intern['id']; ?>" 
                               class="filter-link <?php echo $filter_id == $intern['id'] ? 'active' : ''; ?>">
                                <?php echo htmlspecialchars($intern['first_name'] . ' ' . $intern['last_name']); ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </aside>

            <section class="journal-feed">
                
                <?php if (empty($journals)): ?>
                    <div class="dashboard-card empty-state" style="margin: 0;">
                        <span style="font-size: 3rem;">📝</span>
                        <p style="margin-top: 15px;">No journal entries found for this selection.</p>
                    </div>
                <?php else: ?>

                    <?php foreach($journals as $journal): ?>
                        
                        <?php 
                            $has_challenges = !empty(trim($journal['challenges'])); 
                            $has_feelings = !empty(trim($journal['feelings'] ?? ''));
                        ?>
                        
                        <div class="journal-card <?php echo $has_challenges ? 'has-challenges' : ''; ?>">
                            
                            <div class="journal-header">
                                <h2 class="journal-title"><?php echo htmlspecialchars($journal['title']); ?></h2>
                                <div class="journal-meta">
                                    <span class="intern-badge">👤 <?php echo htmlspecialchars($journal['first_name'] . ' ' . $journal['last_name']); ?></span>
                                    <span>📅 <?php echo date('M d, Y', strtotime($journal['journal_date'])); ?></span>
                                </div>
                            </div>

                            <div class="section-label">What was accomplished</div>
                            <div class="journal-content">
                                <?php echo nl2br(htmlspecialchars($journal['content'])); ?>
                            </div>

                            <!-- 🌟 NEW: DISPLAY FEELINGS 🌟 -->
                            <?php if ($has_feelings): ?>
                                <div class="section-label" style="color: #0284c7; margin-top: 15px;">Mood / Feelings</div>
                                <div class="journal-content" style="background-color: #e0f2fe; border-left: 4px solid #0284c7; padding: 12px; border-radius: 4px; color: #0f172a;">
                                    <?php echo nl2br(htmlspecialchars($journal['feelings'])); ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($has_challenges): ?>
                                <div class="section-label" style="color: #e67e22; margin-top: 15px;">Reported Challenges</div>
                                <div class="journal-challenges">
                                    <?php echo nl2br(htmlspecialchars($journal['challenges'])); ?>
                                </div>
                            <?php endif; ?>

                        </div>

                    <?php endforeach; ?>

                <?php endif; ?>

            </section>

        </main>
    </div>

</body>
</html>