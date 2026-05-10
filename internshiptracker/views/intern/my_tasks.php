<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'intern') {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../../config/db_connect.php';
$intern_id = $_SESSION['user_id'];

// 🌟 AUTO-SETUP: Add columns for pinning and custom ordering if they don't exist
try {
    $pdo->exec("ALTER TABLE Tasks ADD COLUMN is_pinned TINYINT(1) DEFAULT 0 AFTER status");
    $pdo->exec("ALTER TABLE Tasks ADD COLUMN display_order INT DEFAULT 0 AFTER is_pinned");
} catch (PDOException $e) {
    // Columns likely already exist, silently ignore
}

// 🌟 INLINE ACTION: Handle Pin Toggling
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_pin'])) {
    $task_id = $_POST['task_id'];
    $stmt = $pdo->prepare("UPDATE Tasks SET is_pinned = NOT COALESCE(is_pinned, 0) WHERE id = ? AND intern_id = ?");
    $stmt->execute([$task_id, $intern_id]);
    header("Location: my_tasks.php");
    exit();
}

// 🌟 INLINE ACTION: Handle Drag and Drop Order Saving via AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_order'])) {
    $order_data = json_decode($_POST['update_order'], true);
    foreach ($order_data as $item) {
        $stmt = $pdo->prepare("UPDATE Tasks SET display_order = ? WHERE id = ? AND intern_id = ?");
        $stmt->execute([$item['order'], $item['id'], $intern_id]);
    }
    exit('Order saved');
}

// 🌟 Fetch user details for the sidebar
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

try {
    // 🌟 UPDATED: Fetch tasks ordered by Pinned Status, Custom Order, then Deadline
    $sql = "SELECT * FROM Tasks WHERE intern_id = ? ORDER BY is_pinned DESC, display_order ASC, deadline ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$intern_id]);
    $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $tasks = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Tasks | Internship Tracker</title>
    <link rel="stylesheet" href="../../assets/css/mytasks.css?v=<?php echo time(); ?>">
    <style>
        .checklist {
            list-style: none;
            padding: 0;
            margin: 10px 0 20px 0;
            text-align: left;
        }
        .checklist-item {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: 8px;
            padding: 8px;
            background: #f8fafc;
            border-radius: 6px;
            border: 1px solid #e2e8f0;
            transition: background 0.2s;
        }
        .checklist-item:hover {
            background: #f1f5f9;
        }
        .checklist-checkbox {
            margin-top: 4px;
            cursor: pointer;
            width: 16px;
            height: 16px;
            accent-color: #10b981;
        }
        .checklist-text {
            font-size: 0.95rem;
            color: #475569;
            transition: color 0.2s, text-decoration 0.2s;
            line-height: 1.4;
        }
        .checklist-text.completed {
            text-decoration: line-through;
            color: #94a3b8;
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
                <a href="my_tasks.php" class="active">My Tasks</a>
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
                <h2>My Tasks</h2>
                <p>Manage, track, and submit your assigned deliverables.</p>
            </div>

            <?php if(isset($_GET['success'])): ?>
                <div style="background-color: #dcfce7; color: #16a34a; border: 1px solid #bbf7d0; padding: 15px; border-radius: 8px; margin-bottom: 25px; font-weight: bold; text-align: center;">
                    <?php echo htmlspecialchars($_GET['success']); ?>
                </div>
            <?php endif; ?>
            
            <?php if(isset($_GET['error'])): ?>
                <div style="background-color: #fee2e2; color: #dc2626; border: 1px solid #fecaca; padding: 15px; border-radius: 8px; margin-bottom: 25px; font-weight: bold; text-align: center;">
                    <?php echo htmlspecialchars($_GET['error']); ?>
                </div>
            <?php endif; ?>

            <!-- 🌟 FILTER AND SEARCH CONTROLS 🌟 -->
            <div class="task-controls">
                <input type="text" id="searchBar" class="search-bar" placeholder="🔍 Search projects or task titles..." oninput="filterTasks()">
                <select id="taskFilter" onchange="filterTasks()">
                    <option value="all">All Tasks</option>
                    <option value="recent">Recent (Due < 7 days)</option>
                </select>
            </div>

            <section class="task-section">
                <?php if(empty($tasks)): ?>
                    <div class="no-tasks">
                        <span style="font-size: 2.5rem; display: block; margin-bottom: 10px;">🎉</span>
                        No tasks assigned yet. Check back later!
                    </div>
                <?php else: ?>
                    <div class="task-grid" id="taskGrid">
                        <?php foreach($tasks as $task): ?>
                            <!-- Data attributes added for JS Search, Filter, and Reordering -->
                            <div class="task-card <?php echo $task['status']; ?> <?php echo $task['is_pinned'] ? 'pinned' : ''; ?>" 
                                 draggable="true" 
                                 data-id="<?php echo $task['id']; ?>" 
                                 data-deadline="<?php echo $task['deadline']; ?>">
                                 
                                <div class="task-header-flex">
                                    <div class="task-header" style="margin:0; padding:0; border:none;">
                                        <?php 
                                            $display_status = ucfirst($task['status']);
                                            if ($task['status'] === 'submitted') $display_status = 'Pending Grading';
                                            if ($task['status'] === 'completed') $display_status = 'Graded';
                                        ?>
                                        <span class="status-label"><?php echo $display_status; ?></span>
                                        <span class="deadline">Due: <?php echo date('M d, Y', strtotime($task['deadline'])); ?></span>
                                    </div>
                                    
                                    <!-- 🌟 PIN BUTTON 🌟 -->
                                    <form action="my_tasks.php" method="POST" style="margin:0;">
                                        <input type="hidden" name="toggle_pin" value="1">
                                        <input type="hidden" name="task_id" value="<?php echo $task['id']; ?>">
                                        <button type="submit" class="pin-btn <?php echo $task['is_pinned'] ? 'active' : ''; ?>" title="Pin/Unpin Task">
                                            <?php echo $task['is_pinned'] ? '📌' : '📍'; ?>
                                        </button>
                                    </form>
                                </div>
                                
                                <h3 class="task-title"><?php echo htmlspecialchars($task['title']); ?></h3>
                                
                                <!-- 🌟 INTERACTIVE CHECKLIST RENDERING 🌟 -->
                                <?php
                                    $desc = htmlspecialchars($task['description']);
                                    // Identify if the description is formatted as a numbered list (e.g., "1. Instruction")
                                    if (preg_match('/^\d+\.\s/m', $desc)) {
                                        // Split by newlines
                                        $lines = explode("\n", $desc);
                                        echo '<ul class="checklist">';
                                        foreach ($lines as $index => $line) {
                                            $line = trim($line);
                                            if (!empty($line)) {
                                                // Generate a unique ID for each checklist item
                                                $checkId = "task_" . $task['id'] . "_check_" . $index;
                                                echo '<li class="checklist-item">';
                                                // Checkbox disabled if the task isn't ongoing/pending
                                                $disabledAttr = ($task['status'] === 'submitted' || $task['status'] === 'completed') ? 'disabled' : '';
                                                echo '<input type="checkbox" id="' . $checkId . '" class="checklist-checkbox" data-task-id="' . $task['id'] . '" ' . $disabledAttr . ' onclick="toggleChecklistText(this)">';
                                                echo '<label for="' . $checkId . '" class="checklist-text">' . nl2br($line) . '</label>';
                                                echo '</li>';
                                            }
                                        }
                                        echo '</ul>';
                                    } else {
                                        // Fallback for old tasks that might not use the numbered list format
                                        echo '<p>' . nl2br($desc) . '</p>';
                                    }
                                ?>
                                
                                <div class="task-actions">
                                    <?php if($task['status'] == 'pending'): ?>
                                        <form action="../../controllers/InternController.php" method="POST">
                                            <input type="hidden" name="task_id" value="<?php echo $task['id']; ?>">
                                            <button type="submit" name="action" value="start_task" class="btn-start">Start Task</button>
                                        </form>

                                    <?php elseif($task['status'] == 'ongoing'): ?>
                                        <form action="../../controllers/InternController.php" method="POST" enctype="multipart/form-data">
                                            <input type="hidden" name="action" value="submit_task_file">
                                            <input type="hidden" name="task_id" value="<?php echo $task['id']; ?>">
                                            
                                            <label style="display: block; font-weight: 700; margin-bottom: 8px; font-size: 0.85rem; color: #1e293b;">Upload Work to Submit:</label>
                                            <input type="file" name="task_file" required style="margin-bottom: 10px; width: 100%;">
                                            
                                            <button type="submit" class="btn-submit">Upload & Submit</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if (!empty($task['file_path'])): ?>
                                        <div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #e2e8f0; font-size: 0.85rem;">
                                            <strong style="color: #475569;">Attached File:</strong> <br>
                                            <a href="../../uploads/tasks/<?php echo htmlspecialchars($task['file_path']); ?>" target="_blank" style="color: #0284c7; text-decoration: none; font-weight: bold; display: inline-block; margin-top: 5px;">
                                                📎 View Submitted File
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>

    <script>
        // 🌟 JAVASCRIPT: CHECKLIST LOCAL STORAGE 🌟
        document.addEventListener('DOMContentLoaded', () => {
            const checkboxes = document.querySelectorAll('.checklist-checkbox');
            
            // Load saved state on page load
            checkboxes.forEach(cb => {
                const isChecked = localStorage.getItem(cb.id) === 'true';
                cb.checked = isChecked;
                if (isChecked) {
                    const label = cb.nextElementSibling;
                    if (label) label.classList.add('completed');
                }
            });
        });

        function toggleChecklistText(checkbox) {
            const label = checkbox.nextElementSibling;
            if (checkbox.checked) {
                label.classList.add('completed');
                localStorage.setItem(checkbox.id, 'true');
            } else {
                label.classList.remove('completed');
                localStorage.setItem(checkbox.id, 'false');
            }
        }

        // 🌟 JAVASCRIPT: FILTER & SEARCH 🌟
        function filterTasks() {
            const searchQuery = document.getElementById('searchBar').value.toLowerCase();
            const filterType = document.getElementById('taskFilter').value;
            const cards = document.querySelectorAll('.task-card');
            
            const today = new Date();

            cards.forEach(card => {
                const title = card.querySelector('.task-title').innerText.toLowerCase();
                const deadline = new Date(card.getAttribute('data-deadline'));
                
                // Calculate days remaining
                const timeDiff = deadline.getTime() - today.getTime();
                const daysRemaining = timeDiff / (1000 * 3600 * 24);
                
                let matchesSearch = title.includes(searchQuery);
                let matchesFilter = true;
                
                if (filterType === 'recent') {
                    matchesFilter = daysRemaining >= 0 && daysRemaining <= 7;
                }

                if (matchesSearch && matchesFilter) {
                    card.style.display = 'block';
                } else {
                    card.style.display = 'none';
                }
            });
        }

        // 🌟 JAVASCRIPT: DRAG AND DROP REORDERING 🌟
        const grid = document.getElementById('taskGrid');
        if (grid) {
            let draggedCard = null;

            grid.addEventListener('dragstart', (e) => {
                // Ensure we are dragging the card, not inner text/inputs
                let target = e.target.closest('.task-card');
                // Prevent dragging if the user is interacting with a checklist item
                if(target && !e.target.closest('.checklist-checkbox') && !e.target.closest('.checklist-text')) {
                    draggedCard = target;
                    setTimeout(() => target.classList.add('dragging'), 0);
                } else {
                    e.preventDefault();
                }
            });

            grid.addEventListener('dragend', (e) => {
                let target = e.target.closest('.task-card');
                if(target) {
                    target.classList.remove('dragging');
                    draggedCard = null;
                    saveNewOrder(); // Save to DB via AJAX when drop finishes
                }
            });

            grid.addEventListener('dragover', (e) => {
                e.preventDefault();
                if(!draggedCard) return;
                
                const afterElement = getDragAfterElement(grid, e.clientY);
                if (afterElement == null) {
                    grid.appendChild(draggedCard);
                } else {
                    grid.insertBefore(draggedCard, afterElement);
                }
            });

            function getDragAfterElement(container, y) {
                const draggableElements = [...container.querySelectorAll('.task-card:not(.dragging)')];

                return draggableElements.reduce((closest, child) => {
                    const box = child.getBoundingClientRect();
                    const offset = y - box.top - box.height / 2;
                    if (offset < 0 && offset > closest.offset) {
                        return { offset: offset, element: child };
                    } else {
                        return closest;
                    }
                }, { offset: Number.NEGATIVE_INFINITY }).element;
            }

            // Sends the new order quietly to the PHP script above
            function saveNewOrder() {
                const cards = [...grid.querySelectorAll('.task-card')];
                const orderData = cards.map((card, index) => {
                    return { id: card.getAttribute('data-id'), order: index };
                });

                const formData = new URLSearchParams();
                formData.append('update_order', JSON.stringify(orderData));

                fetch('my_tasks.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: formData.toString()
                }).catch(err => console.error("Error saving order:", err));
            }
        }
    </script>
</body>
</html>