<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'intern') {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../../config/db_connect.php';
$intern_id = $_SESSION['user_id'];

// 🌟 AUTO-SETUP: Add 'feelings' column to your database automatically if it doesn't exist
try {
    $pdo->exec("ALTER TABLE DailyJournals ADD COLUMN feelings VARCHAR(255) NULL AFTER content");
} catch (PDOException $e) {
    // Silently ignore if column already exists
}

// 🌟 Fetch user details (name and profile pic) from DB for the sidebar
try {
    $stmt = $pdo->prepare("SELECT first_name, last_name, profile_picture FROM Users WHERE id = ?");
    $stmt->execute([$intern_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $first_name = !empty($user['first_name']) ? $user['first_name'] : ($_SESSION['first_name'] ?? 'Intern');
    $last_name = !empty($user['last_name']) ? $user['last_name'] : ($_SESSION['last_name'] ?? '');
    $profile_pic = $user['profile_picture'] ?? null;

    $full_name = trim($first_name . ' ' . $last_name);
    $initials = strtoupper(substr($first_name, 0, 1) . substr($last_name, 0, 1));

} catch(PDOException $e) {
    $first_name = $_SESSION['first_name'] ?? 'Intern';
    $last_name = $_SESSION['last_name'] ?? '';
    $full_name = trim($first_name . ' ' . $last_name);
    $initials = strtoupper(substr($first_name, 0, 1) . substr($last_name, 0, 1));
    $profile_pic = null;
}

// Fetch all journals for this intern
try {
    $sql = "SELECT * FROM DailyJournals WHERE user_id = ? ORDER BY journal_date DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$intern_id]);
    $journals = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $journals = [];
}

// 🌟 NEW: Group journals by Date for the Calendar JS and Count Today's limit
$journals_by_date = [];
$today_count = 0;
// Note: We use the actual server date as the source of truth for "Today"
$server_today = date('Y-m-d'); 

foreach ($journals as $entry) {
    // Extract just the YYYY-MM-DD from the datetime
    $date_only = date('Y-m-d', strtotime($entry['journal_date']));
    
    if (!isset($journals_by_date[$date_only])) {
        $journals_by_date[$date_only] = [];
    }
    $journals_by_date[$date_only][] = $entry;

    if ($date_only === $server_today) {
        $today_count++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Daily Journal | Internship Tracker</title>
    <link rel="stylesheet" href="../../assets/css/dailyjournal.css?v=<?php echo time(); ?>">
</head>
<body>

    <div class="dashboard-container">
        
        <aside class="sidebar">
            <div class="sidebar-logo">InternTrack</div>
            <div class="nav-section-title">Intern</div>
            <nav class="sidebar-nav">
                <a href="intern_dashboard.php">My Dashboard</a>
                <a href="daily_journal.php" class="active">Daily Journal</a>
                <a href="my_tasks.php">My Tasks</a>
                <a href="internprofile.php">My Profile</a>
            </nav>

            <div class="sidebar-footer">
                <div class="user-profile">
                    <?php if($profile_pic): ?>
                        <img src="../../uploads/profiles/<?php echo htmlspecialchars($profile_pic); ?>" alt="Avatar" class="user-avatar" style="width: 32px; height: 32px; border-radius: 50%; object-fit: cover;">
                    <?php else: ?>
                        <div class="user-avatar"><?php echo $initials; ?></div>
                    <?php endif; ?>
                    <div class="user-info">
                        <div class="name"><?php echo htmlspecialchars($full_name); ?></div>
                        <div class="role">Intern · Batch 2026</div>
                    </div>
                </div>
                <a href="../../controllers/AuthController.php?action=logout" class="logout-btn">Log Out</a>
            </div>
        </aside>

        <main class="main-content">
            
            <div class="page-header">
                <h2>My Journal</h2>
                <p>Document your daily progress via the Interactive Calendar.</p>
            </div>

            <?php if(isset($_GET['success'])): ?>
                <div style="background-color: #dcfce7; color: #16a34a; border: 1px solid #bbf7d0; padding: 15px; border-radius: 8px; margin-bottom: 25px; font-weight: bold; text-align: center;">
                    ✓ Journal entry saved successfully!
                </div>
            <?php endif; ?>

            <!-- 🌟 CONTROLS & TOGGLE 🌟 -->
            <div class="journal-controls">
                <div class="mode-toggle">
                    <button id="btnCreateMode" class="toggle-btn active" onclick="setMode('create')">Create Journal</button>
                    <button id="btnViewMode" class="toggle-btn" onclick="setMode('view')">View Journals</button>
                </div>
                
                <div class="month-nav">
                    <button onclick="changeMonth(-1)">&laquo; Prev</button>
                    <h3 id="currentMonthLabel">May 2026</h3>
                    <button onclick="changeMonth(1)">Next &raquo;</button>
                </div>
            </div>

            <!-- 🌟 CALENDAR GRID 🌟 -->
            <div class="calendar-wrapper">
                <div class="calendar-header">
                    <div>Sun</div><div>Mon</div><div>Tue</div><div>Wed</div><div>Thu</div><div>Fri</div><div>Sat</div>
                </div>
                <div id="calendarGrid" class="calendar-grid">
                    <!-- JS injects dates here -->
                </div>
            </div>
            
        </main>
    </div>

    <!-- 🌟 MODAL: CREATE JOURNAL 🌟 -->
    <div id="createModal" class="modal-overlay">
        <div class="modal-content">
            <span class="modal-close" onclick="closeModals()">&times;</span>
            <h2 style="margin-top:0; border-bottom: 2px solid #f1f5f9; padding-bottom: 10px;">New Entry for Today</h2>
            
            <?php if ($today_count >= 2): ?>
                <div style="background-color: #f8fafc; color: #475569; border: 1px solid #e2e8f0; padding: 30px 20px; border-radius: 8px; margin-top: 20px; text-align: center;">
                    <span style="font-size: 2.5rem; display: block; margin-bottom: 10px;">📝</span>
                    <strong style="font-size: 1.1rem; color: #0f172a; display: block; margin-bottom: 5px;">Daily Limit Reached</strong>
                    You have already submitted the maximum of 2 journal entries for today. Great job! Come back tomorrow.
                </div>
            <?php else: ?>
                <p style="color: #64748b; font-size: 0.9rem; margin-bottom: 15px; font-weight: 600;">
                    You have submitted <?php echo $today_count; ?> of 2 allowed entries today.
                </p>
                
                <form action="../../controllers/InternController.php" method="POST" class="journal-form">
                    <input type="hidden" name="action" value="submit_journal">
                    
                    <label for="title" style="display:block; font-weight:bold; margin-bottom:5px;">Work Summary (Title)</label>
                    <input type="text" name="title" id="title" required style="width:100%; padding:10px; border-radius:6px; border:1px solid #cbd5e1; margin-bottom:15px; font-family:inherit;">

                    <label for="content" style="display:block; font-weight:bold; margin-bottom:5px;">What did you accomplish today?</label>
                    <textarea name="content" id="content" required style="width:100%; padding:10px; border-radius:6px; border:1px solid #cbd5e1; margin-bottom:15px; height:100px; font-family:inherit;"></textarea>

                    <!-- 🌟 NEW QUESTION: FEELINGS 🌟 -->
                    <label for="feelings" style="display:block; font-weight:bold; margin-bottom:5px;">How did you feel the entire day?</label>
                    <input type="text" name="feelings" id="feelings" placeholder="e.g., Productive, exhausted, inspired..." required style="width:100%; padding:10px; border-radius:6px; border:1px solid #cbd5e1; margin-bottom:15px; font-family:inherit;">

                    <label for="challenges" style="display:block; font-weight:bold; margin-bottom:5px;">Challenges / Blockers (Optional)</label>
                    <textarea name="challenges" id="challenges" style="width:100%; padding:10px; border-radius:6px; border:1px solid #cbd5e1; margin-bottom:15px; height:60px; font-family:inherit;"></textarea>

                    <button type="submit" class="submit-btn" style="width:100%;">Save Journal Entry</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- 🌟 MODAL: VIEW JOURNALS 🌟 -->
    <div id="viewModal" class="modal-overlay">
        <div class="modal-content">
            <span class="modal-close" onclick="closeModals()">&times;</span>
            <h2 id="viewModalTitle" style="margin-top:0; border-bottom: 2px solid #f1f5f9; padding-bottom: 10px;">Journals for Date</h2>
            <div id="viewModalBody">
                <!-- JS injects journal cards here -->
            </div>
        </div>
    </div>

    <!-- 🌟 MODAL: CUSTOM ALERT NOTIFICATION 🌟 -->
    <div id="alertModal" class="modal-overlay">
        <div class="modal-content" style="max-width: 400px; text-align: center; padding: 40px 30px;">
            <span class="modal-close" onclick="closeModals()">&times;</span>
            <div style="font-size: 3.5rem; margin-bottom: 15px; line-height: 1;">⚠️</div>
            <h3 style="margin-top: 0; color: #0f172a; margin-bottom: 10px; font-size: 1.4rem;">Notice</h3>
            <p id="alertModalMessage" style="color: #64748b; margin-bottom: 25px; font-size: 1rem;"></p>
            <button onclick="closeModals()" class="submit-btn" style="background-color: #64748b; width: auto; padding: 10px 30px; border-radius: 8px; color: white; border: none; font-weight: bold; cursor: pointer; transition: 0.2s;">Got it</button>
        </div>
    </div>

    <!-- 🌟 JAVASCRIPT LOGIC 🌟 -->
    <script>
        // Data injected from PHP
        const journalsData = <?php echo json_encode($journals_by_date); ?>;
        const serverToday = '<?php echo $server_today; ?>'; // Format: YYYY-MM-DD
        
        let currentMode = 'create'; // 'create' or 'view'
        
        // Start calendar based on server's current date (Context: May 2026)
        let displayDate = new Date(serverToday);
        let displayMonth = displayDate.getMonth();
        let displayYear = displayDate.getFullYear();

        const monthNames = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];

        // --- Core UI Functions ---
        
        function showAlert(message) {
            document.getElementById('alertModalMessage').innerText = message;
            document.getElementById('alertModal').style.display = 'flex';
        }

        function setMode(mode) {
            currentMode = mode;
            document.getElementById('btnCreateMode').classList.remove('active');
            document.getElementById('btnViewMode').classList.remove('active');
            
            if (mode === 'create') {
                document.getElementById('btnCreateMode').classList.add('active');
            } else {
                document.getElementById('btnViewMode').classList.add('active');
            }
        }

        function changeMonth(direction) {
            displayMonth += direction;
            if (displayMonth > 11) {
                displayMonth = 0;
                displayYear++;
            } else if (displayMonth < 0) {
                displayMonth = 11;
                displayYear--;
            }
            
            // Restriction: Calendar cannot go below Year 2026
            if (displayYear < 2026) {
                displayYear = 2026;
                displayMonth = 0; // Lock to Jan 2026
                showAlert("The tracker did not exist prior to 2026.");
            }
            
            renderCalendar();
        }

        function renderCalendar() {
            document.getElementById('currentMonthLabel').innerText = monthNames[displayMonth] + " " + displayYear;
            const grid = document.getElementById('calendarGrid');
            grid.innerHTML = '';

            const firstDayIndex = new Date(displayYear, displayMonth, 1).getDay();
            const daysInMonth = new Date(displayYear, displayMonth + 1, 0).getDate();

            // Empty slots before 1st of month
            for (let i = 0; i < firstDayIndex; i++) {
                let emptyCell = document.createElement('div');
                emptyCell.className = 'calendar-cell empty';
                grid.appendChild(emptyCell);
            }

            // Fill actual days
            for (let day = 1; day <= daysInMonth; day++) {
                let cell = document.createElement('div');
                cell.className = 'calendar-cell';
                
                // Format current cell date to YYYY-MM-DD for accurate comparison
                let mm = (displayMonth + 1).toString().padStart(2, '0');
                let dd = day.toString().padStart(2, '0');
                let cellDateString = `${displayYear}-${mm}-${dd}`;

                // Add Day Number
                let dayNum = document.createElement('div');
                dayNum.className = 'date-num';
                dayNum.innerText = day;
                cell.appendChild(dayNum);

                // Highlight Today
                if (cellDateString === serverToday) {
                    cell.classList.add('cell-today');
                }

                // Check if Journals exist on this day
                if (journalsData[cellDateString]) {
                    let indicator = document.createElement('div');
                    indicator.className = 'journal-indicator';
                    let count = journalsData[cellDateString].length;
                    indicator.innerText = `${count} Entry${count > 1 ? 's' : ''}`;
                    cell.appendChild(indicator);
                }

                // Handle Click Event based on Mode and Restrictions
                cell.onclick = () => handleDayClick(cellDateString);

                grid.appendChild(cell);
            }
        }

        // --- Interaction Logic ---

        function handleDayClick(clickedDate) {
            if (currentMode === 'create') {
                // Restriction: Cannot submit in past or future
                if (clickedDate > serverToday) {
                    showAlert("You cannot submit journals for future dates.");
                } else if (clickedDate < serverToday) {
                    showAlert("You cannot submit journals for past dates.");
                } else {
                    // It is today! Open Create Form.
                    document.getElementById('createModal').style.display = 'flex';
                }
            } 
            else if (currentMode === 'view') {
                // Look for journals on this date
                if (journalsData[clickedDate] && journalsData[clickedDate].length > 0) {
                    openViewModal(clickedDate, journalsData[clickedDate]);
                } else {
                    showAlert("No journals were written on this date.");
                }
            }
        }

        function openViewModal(dateString, entries) {
            document.getElementById('viewModalTitle').innerText = "Journals for " + dateString;
            const body = document.getElementById('viewModalBody');
            body.innerHTML = ''; // Clear previous

            entries.forEach((entry, index) => {
                
                // 🌟 RENDER THE NEW FEELINGS DATA IN THE VIEW CARD 🌟
                let feelingsHtml = '';
                if (entry.feelings) {
                    feelingsHtml = `<div style="background:#e0f2fe; padding:10px; border-radius:6px; margin-top:10px; border:1px solid #bae6fd;">
                                        <strong style="color:#0284c7;">Mood/Feelings:</strong> ${entry.feelings}
                                      </div>`;
                }

                let challengesHtml = '';
                if (entry.challenges) {
                    challengesHtml = `<div style="background:#fef2f2; padding:10px; border-radius:6px; margin-top:10px; border:1px solid #fca5a5;">
                                        <strong style="color:#dc2626;">Challenges:</strong> ${entry.challenges.replace(/\n/g, '<br>')}
                                      </div>`;
                }

                let card = `
                    <div class="view-card">
                        <span style="float:right; font-size:0.8rem; color:#94a3b8;">Entry #${index + 1}</span>
                        <h4>${entry.title}</h4>
                        <p>${entry.content.replace(/\n/g, '<br>')}</p>
                        ${feelingsHtml}
                        ${challengesHtml}
                    </div>
                `;
                body.innerHTML += card;
            });

            document.getElementById('viewModal').style.display = 'flex';
        }

        function closeModals() {
            document.getElementById('createModal').style.display = 'none';
            document.getElementById('viewModal').style.display = 'none';
            document.getElementById('alertModal').style.display = 'none';
        }

        // Initialize Calendar on Page Load
        renderCalendar();
    </script>
</body>
</html>