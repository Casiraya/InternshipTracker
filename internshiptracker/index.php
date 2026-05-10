<?php
// Start session gracefully
if (session_status() === PHP_SESSION_NONE) { session_start(); }

// Safely connect to the database
$db_path = 'config/db_connect.php';
$pdo = null;
if (file_exists($db_path)) {
    require_once $db_path;
}

// Default Live Data Variables
$totalInterns = 0;
$onTimeToday = 0;
$lateToday = 0;
$internsList = [];

if ($pdo) {
    try {
        // 1. Get Total Active Interns
        $stmt = $pdo->query("SELECT COUNT(*) FROM Users WHERE role = 'intern'");
        $totalInterns = $stmt->fetchColumn() ?: 0;
        
        // 2. LIVE ATTENDANCE LOGIC: Calculate On-Time vs Late based on their specific schedule!
        $today_day = strtolower(date('D')); // returns 'mon', 'tue', 'wed', etc.
        
        try {
            $sql = "SELECT a.clock_in_time, s.$today_day as shift 
                    FROM AttendanceLogs a 
                    LEFT JOIN Schedules s ON a.user_id = s.user_id 
                    WHERE DATE(a.clock_in_time) = CURDATE()";
            $logs = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

            foreach ($logs as $log) {
                $clock_in = strtotime($log['clock_in_time']);
                $shift = $log['shift'];

                // If no schedule is set, or it's their day off, we default to counting them as on-time
                if (empty($shift) || $shift === 'Off') {
                    $onTimeToday++;
                    continue;
                }

                // Extract their start time from the schedule string (e.g., "08:00 AM - 05:00 PM")
                $shifts = explode(',', $shift);
                $first_shift = explode('-', $shifts[0]);
                $start_time_str = trim($first_shift[0]); 

                // Create a strict timestamp for today at their required start time
                $shift_start = strtotime(date('Y-m-d') . ' ' . $start_time_str);

                // Check if they clocked in past the start time (giving a 15-minute grace period: 900 seconds)
                if ($clock_in > ($shift_start + 900)) { 
                    $lateToday++;
                } else {
                    $onTimeToday++;
                }
            }
        } catch (PDOException $e) { 
            // Silently ignore if tables don't exist yet
        }

        // 3. Get Real Intern Progress (Up to 3 for the mockup)
        $stmt = $pdo->query("SELECT id, first_name, last_name FROM Users WHERE role = 'intern' LIMIT 3");
        $dbInterns = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $colorClasses = ['bg-emerald-light', 'bg-blue-light', 'bg-orange-light'];
        $barClasses = ['', 'bg-blue', ''];
        $i = 0;

        foreach ($dbInterns as $intern) {
            $hours = 0;
            try {
                // Calculate exact hours worked using MINUTES for accuracy, then converting to hours
                $hStmt = $pdo->prepare("SELECT SUM(TIMESTAMPDIFF(MINUTE, clock_in_time, clock_out_time)) FROM AttendanceLogs WHERE user_id = ? AND clock_out_time IS NOT NULL");
                $hStmt->execute([$intern['id']]);
                $minutes = $hStmt->fetchColumn() ?: 0;
                $hours = round($minutes / 60, 1);
            } catch (PDOException $e) {}
            
            // Assume 400 hours is the total required for the internship
            $percent = min(round(($hours / 400) * 100), 100);
            $initials = strtoupper(substr($intern['first_name'], 0, 1) . substr($intern['last_name'], 0, 1));
            
            $internsList[] = [
                'initials' => $initials,
                'name' => htmlspecialchars($intern['first_name'] . ' ' . substr($intern['last_name'], 0, 1) . '.'),
                'percent' => $percent,
                'avatar_class' => $colorClasses[$i % 3],
                'bar_class' => $barClasses[$i % 3]
            ];
            $i++;
        }
    } catch (PDOException $e) {
        // Silently ignore main DB errors on landing page to prevent breaking the UI
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>InternTrack | Internship Management Platform</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <link rel="stylesheet" href="assets/css/index.css?v=<?php echo time(); ?>">
</head>
<body>

    <nav class="navbar">
        <a href="index.php" class="logo">
            <div class="logo-dot"></div>
            <span>InternTrack</span>
        </a>
        <div class="nav-links">
            <a href="#features">Features</a>
            <a href="views/auth/login.php">Admin Dashboard</a>
            <a href="views/auth/login.php">Intern Portal</a>
            <a href="#about">About</a>
            <a href="views/auth/signup.php" class="btn-get-started">Get started</a>
        </div>
    </nav>

    <main class="landing-container">
        
        <section class="hero-grid">
            <div class="hero-text">
                <span class="pill-badge">Internship management platform</span>
                <h1>Track internships <br><span class="text-emerald">with precision.</span></h1>
                <p class="hero-sub">A centralized system for administrators and student interns — real-time attendance, task management, and automated KPI reporting all in one place.</p>
                <div class="hero-actions">
                    <a href="views/auth/login.php" class="btn-emerald">Intern portal</a>
                    <a href="views/auth/login.php" class="btn-link">Admin dashboard →</a>
                </div>
            </div>

            <div class="hero-visual">
                <div class="mockup-card">
                    <p class="mockup-label">Admin dashboard — live view</p>
                    <div class="mockup-stats">
                        <div class="m-card"><span>Active interns</span><strong><?php echo $totalInterns; ?></strong></div>
                        <div class="m-card"><span>On time today</span><strong><?php echo $onTimeToday; ?></strong></div>
                        <div class="m-card"><span class="text-orange">Late arrivals</span><strong class="text-orange"><?php echo $lateToday; ?></strong></div>
                    </div>
                    
                    <div class="mockup-progress-list">
                        <p class="mockup-label">Intern progress</p>
                        
                        <?php if(empty($internsList)): ?>
                            <p style="color: #9ca3af; font-size: 0.85rem; padding: 10px 0; font-style: italic;">Awaiting first intern registration...</p>
                        <?php else: ?>
                            <?php foreach($internsList as $intern): ?>
                                <div class="progress-item">
                                    <span class="avatar <?php echo $intern['avatar_class']; ?>"><?php echo $intern['initials']; ?></span> 
                                    <span><?php echo $intern['name']; ?></span>
                                    <div class="bar-bg">
                                        <div class="bar-fill <?php echo $intern['bar_class']; ?>" style="width: <?php echo $intern['percent']; ?>%;"></div>
                                    </div>
                                    <span class="percent"><?php echo $intern['percent']; ?>%</span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        
                    </div>
                </div>
            </div>
        </section>

        <section id="features" class="core-modules">
            <p class="section-tag">Core modules</p>
            <h2 class="section-title">Everything you need to manage practicums</h2>
            <div class="module-grid">
                <div class="feature-card">
                    <span class="icon">🕒</span>
                    <h3>Time & attendance</h3>
                    <p>Secure clock-in/out with time-stamped logs. Auto-flags tardiness and absences based on predefined schedules.</p>
                </div>
                <div class="feature-card">
                    <span class="icon">📝</span>
                    <h3>Daily journal</h3>
                    <p>Structured forms for interns to document daily learnings, submit files, and report on project milestones.</p>
                </div>
                <div class="feature-card">
                    <span class="icon">📁</span>
                    <h3>Task & deliverables</h3>
                    <p>Task assignment with strict deadlines, priority flags, and a dedicated review/approval hub for administrators.</p>
                </div>
                <div class="feature-card">
                    <span class="icon">📊</span>
                    <h3>Automated KPI reports</h3>
                    <p>Algorithmic calculation of required hours, punctuality rates, and deadline adherence compiled into real-time analytics.</p>
                </div>
            </div>
        </section>
    </main>

    <section id="about" class="about-section">
        <div class="landing-container about-grid">
            <div class="about-text">
                <p class="section-tag">How it works</p>
                <h2>Built for accountability and growth.</h2>
                <p>InternTrack was designed to bridge the gap between academic requirements and real-world corporate tracking. We eliminate messy spreadsheets and manual hour-counting.</p>
                <p>By providing a unified portal, students can focus on learning while administrators get instant oversight on performance metrics.</p>
            </div>
            <div class="steps-container">
                <div class="step-card">
                    <div class="step-num">1</div>
                    <div class="step-content">
                        <h4>Interns register & clock in</h4>
                        <p>Students create their secure portal and log their daily attendance in real-time.</p>
                    </div>
                </div>
                <div class="step-card">
                    <div class="step-num">2</div>
                    <div class="step-content">
                        <h4>Admins assign tasks</h4>
                        <p>Supervisors delegate work, set deadlines, and monitor daily journal submissions.</p>
                    </div>
                </div>
                <div class="step-card">
                    <div class="step-num">3</div>
                    <div class="step-content">
                        <h4>KPIs calculate automatically</h4>
                        <p>The system generates final grades and progress bars based on 400 hours of required data.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <main class="landing-container">
        <footer class="landing-footer">
            <div class="footer-left">
                <strong style="color: var(--primary-dark); font-size: 1.1rem;">InternTrack</strong>
            </div>
            <div class="footer-right">
                System proposed by Casiraya, Gomisong & Blanca · April 2026
            </div>
        </footer>
    </main>

</body>
</html>