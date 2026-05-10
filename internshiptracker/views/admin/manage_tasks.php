<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../../config/db_connect.php';
$admin_name = $_SESSION['first_name'];

// 🌟 AUTO-SETUP: Create Group Tables if they don't exist yet
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS InternGroups (
        id INT AUTO_INCREMENT PRIMARY KEY,
        group_name VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS GroupMembers (
        group_id INT NOT NULL,
        intern_id INT NOT NULL,
        PRIMARY KEY (group_id, intern_id),
        FOREIGN KEY (group_id) REFERENCES InternGroups(id) ON DELETE CASCADE,
        FOREIGN KEY (intern_id) REFERENCES Users(id) ON DELETE CASCADE
    )");
} catch(PDOException $e) {
    die("Error creating Group tables: " . $e->getMessage());
}

try {
    // 1. Fetch Interns for the Checkbox Modals
    $interns_stmt = $pdo->query("SELECT id, first_name, last_name FROM Users WHERE role = 'intern' ORDER BY first_name ASC");
    $interns = $interns_stmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. Fetch existing Groups for the modal
    $groups_stmt = $pdo->query("SELECT * FROM InternGroups ORDER BY group_name ASC");
    $groups = $groups_stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Fetch all tasks to display on the board
    $tasks_sql = "
        SELECT t.*, u.first_name, u.last_name 
        FROM Tasks t 
        JOIN Users u ON t.intern_id = u.id 
        ORDER BY 
            CASE t.status 
                WHEN 'submitted' THEN 1  /* Needs review (top priority) */
                WHEN 'ongoing' THEN 2
                WHEN 'pending' THEN 3
                WHEN 'completed' THEN 4
            END, 
            t.deadline ASC
    ";
    $tasks_stmt = $pdo->query($tasks_sql);
    $tasks = $tasks_stmt->fetchAll(PDO::FETCH_ASSOC);

} catch(PDOException $e) {
    die("Database Error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Tasks | Admin Portal</title>
    <link rel="stylesheet" href="../../assets/css/admindashboard.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="../../assets/css/adminmanagetasks.css?v=<?php echo time(); ?>">
    <style>
        .group-search-item:hover { background-color: #f1f2f6 !important; }
        
        /* 🌟 NEW: PERFECTLY PROPORTIONED CLOSE BUTTON HOVER EFFECTS 🌟 */
        #closeGroupIcon:hover, #closeTaskIcon:hover, #closeGroupSearchIcon:hover {
            background-color: #fee2e2 !important;
            color: #dc2626 !important;
        }

        /* Modal Pop-in Animation */
        @keyframes popIn {
            from { transform: scale(0.8); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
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
                <a href="admin_dashboard.php">Dashboard</a>
                <a href="manage_interns.php">Manage Interns</a>
                <a href="manage_tasks.php" class="active">Manage Tasks</a>
                <a href="review_journals.php">Review Journals</a>
            </nav>
            <div class="header-actions">
                <a href="../../controllers/AuthController.php?action=logout" class="logout-btn">Log Out</a>
            </div>
        </header>

        <main class="task-grid">
            
            <section class="dashboard-card">
                <h2>Create Intern Group</h2>
                <p style="color: #7f8c8d; font-size: 0.9rem; margin-bottom: 15px;">Create a group to bulk-assign tasks instantly.</p>
                
                <form action="../../controllers/AdminController.php" method="POST" class="task-form">
                    <input type="hidden" name="action" value="create_group">

                    <div class="form-group">
                        <label>Group Name</label>
                        <input type="text" name="group_name" required placeholder="e.g., Frontend Team">
                    </div>

                    <div class="form-group">
                        <label>Add Members</label>
                        <button type="button" id="openGroupModal" style="background: #f9f9f9; border: 1px solid #bdc3c7; padding: 12px; width: 100%; text-align: left; border-radius: 8px; cursor: pointer; color: #34495e; font-size: 0.95rem; transition: 0.3s;">-- Select Interns --</button>
                    </div>

                    <div id="groupInternModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(44, 62, 80, 0.7); z-index: 1000; align-items: center; justify-content: center;">
                        <div style="background: white; padding: 25px; border-radius: 10px; width: 90%; max-width: 450px; box-shadow: 0 10px 25px rgba(0,0,0,0.2);">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; border-bottom: 2px solid #ecf0f1; padding-bottom: 10px;">
                                <h3 style="margin: 0; color: #2c3e50; font-size: 1.2rem;">Select Group Members</h3>
                                <!-- 🌟 FIXED CLOSE BUTTON 🌟 -->
                                <button type="button" id="closeGroupIcon" style="background: transparent; border: none; font-size: 1.5rem; cursor: pointer; color: #95a5a6; width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; padding: 0; margin: 0; border-radius: 50%; line-height: 1; transition: 0.2s;">&times;</button>
                            </div>
                            <input type="text" id="groupInternSearch" placeholder="🔍 Search by name..." style="width: 100%; padding: 10px 15px; border: 1px solid #bdc3c7; border-radius: 6px; margin-bottom: 15px; font-size: 0.95rem;">
                            <div style="max-height: 200px; overflow-y: auto; border: 1px solid #ecf0f1; border-radius: 6px; padding: 10px;">
                                <?php foreach($interns as $intern): ?>
                                    <label class="group-checkbox-item" style="display: flex; align-items: center; gap: 12px; padding: 10px 8px; border-bottom: 1px solid #f8f9fa; cursor: pointer;">
                                        <input type="checkbox" name="group_intern_ids[]" value="<?php echo $intern['id']; ?>" style="width: auto;">
                                        <span class="group-name-label"><?php echo htmlspecialchars($intern['first_name'] . ' ' . $intern['last_name']); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" id="doneGroupBtn" style="background: #086b23; color: white; padding: 12px; border: none; border-radius: 6px; width: 100%; margin-top: 15px; cursor: pointer; font-weight: bold;">Save Members</button>
                        </div>
                    </div>

                    <button type="submit" style="background-color: #0f7a38;">Create Group</button>
                </form>
            </section>

            <section class="dashboard-card">
                <h2>Assign New Task</h2>
                
                <form action="../../controllers/AdminController.php" method="POST" class="task-form" id="assignTaskForm">
                    <input type="hidden" name="action" value="create_task">

                    <div class="form-group">
                        <label>Task Title</label>
                        <input type="text" name="title" required placeholder="e.g., Build Login Page">
                    </div>

                    <div class="form-group">
                        <label>Assignment Type</label>
                        <div style="display: flex; gap: 15px; margin-bottom: 5px;">
                            <label style="flex: 1; border: 1px solid #bdc3c7; padding: 10px; border-radius: 8px; cursor: pointer; display: flex; align-items: center; gap: 10px; background: #f9f9f9;" id="labelTypeInterns">
                                <input type="radio" name="assign_type" value="interns" checked onchange="toggleAssignType()"> 
                                Specific Intern(s)
                            </label>
                            <label style="flex: 1; border: 1px solid #bdc3c7; padding: 10px; border-radius: 8px; cursor: pointer; display: flex; align-items: center; gap: 10px; background: white;" id="labelTypeGroup">
                                <input type="radio" name="assign_type" value="group" onchange="toggleAssignType()"> 
                                Intern Group
                            </label>
                        </div>
                    </div>

                    <div class="form-group" id="internSelectionArea">
                        <label>Select Target Intern(s)</label>
                        <button type="button" id="openTaskModal" style="background: #f9f9f9; border: 1px solid #bdc3c7; padding: 12px; width: 100%; text-align: left; border-radius: 8px; cursor: pointer; color: #34495e; font-size: 0.95rem; transition: 0.3s;">-- Select Interns --</button>
                    </div>

                    <div class="form-group" id="groupSelectionArea" style="display: none;">
                        <label>Select Target Group</label>
                        <button type="button" id="openGroupSearchModal" style="background: #f9f9f9; border: 1px solid #bdc3c7; padding: 12px; width: 100%; text-align: left; border-radius: 8px; cursor: pointer; color: #34495e; font-size: 0.95rem; transition: 0.3s;">-- Select a Group --</button>
                        <input type="hidden" name="group_id" id="selectedGroupId" value="">
                    </div>

                    <div id="taskInternModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(44, 62, 80, 0.7); z-index: 1000; align-items: center; justify-content: center;">
                        <div style="background: white; padding: 25px; border-radius: 10px; width: 90%; max-width: 450px; box-shadow: 0 10px 25px rgba(0,0,0,0.2);">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; border-bottom: 2px solid #ecf0f1; padding-bottom: 10px;">
                                <h3 style="margin: 0; color: #2c3e50; font-size: 1.2rem;">Select Assignees</h3>
                                <!-- 🌟 FIXED CLOSE BUTTON 🌟 -->
                                <button type="button" id="closeTaskIcon" style="background: transparent; border: none; font-size: 1.5rem; cursor: pointer; color: #95a5a6; width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; padding: 0; margin: 0; border-radius: 50%; line-height: 1; transition: 0.2s;">&times;</button>
                            </div>
                            <input type="text" id="taskInternSearch" placeholder="🔍 Search by name..." style="width: 100%; padding: 10px 15px; border: 1px solid #bdc3c7; border-radius: 6px; margin-bottom: 15px; font-size: 0.95rem;">
                            <div style="max-height: 250px; overflow-y: auto; border: 1px solid #ecf0f1; border-radius: 6px; padding: 10px;">
                                <?php foreach($interns as $intern): ?>
                                    <label class="task-checkbox-item" style="display: flex; align-items: center; gap: 12px; padding: 10px 8px; border-bottom: 1px solid #f8f9fa; cursor: pointer;">
                                        <input type="checkbox" name="intern_ids[]" value="<?php echo $intern['id']; ?>" style="width: auto;">
                                        <span class="task-name-label"><?php echo htmlspecialchars($intern['first_name'] . ' ' . $intern['last_name']); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" id="doneTaskBtn" style="background: #2ecc71; color: white; padding: 12px; border: none; border-radius: 6px; width: 100%; margin-top: 15px; cursor: pointer; font-weight: bold;">Done Selecting</button>
                        </div>
                    </div>

                    <div id="taskGroupModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(44, 62, 80, 0.7); z-index: 1000; align-items: center; justify-content: center;">
                        <div style="background: white; padding: 25px; border-radius: 10px; width: 90%; max-width: 450px; box-shadow: 0 10px 25px rgba(0,0,0,0.2);">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; border-bottom: 2px solid #ecf0f1; padding-bottom: 10px;">
                                <h3 style="margin: 0; color: #2c3e50; font-size: 1.2rem;">Select Group</h3>
                                <!-- 🌟 FIXED CLOSE BUTTON 🌟 -->
                                <button type="button" id="closeGroupSearchIcon" style="background: transparent; border: none; font-size: 1.5rem; cursor: pointer; color: #95a5a6; width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; padding: 0; margin: 0; border-radius: 50%; line-height: 1; transition: 0.2s;">&times;</button>
                            </div>
                            <input type="text" id="groupSearchInput" placeholder="🔍 Search group name..." style="width: 100%; padding: 10px 15px; border: 1px solid #bdc3c7; border-radius: 6px; margin-bottom: 15px; font-size: 0.95rem;">
                            <div style="max-height: 250px; overflow-y: auto; border: 1px solid #ecf0f1; border-radius: 6px; padding: 10px;" id="groupContainer">
                                <?php if(empty($groups)): ?>
                                    <p style="text-align: center; color: #95a5a6; padding: 10px;">No groups found.</p>
                                <?php else: ?>
                                    <?php foreach($groups as $grp): ?>
                                        <div class="group-search-item" onclick="selectGroup('<?php echo $grp['id']; ?>', '<?php echo htmlspecialchars($grp['group_name']); ?>')" style="padding: 12px; border-bottom: 1px solid #f8f9fa; cursor: pointer; transition: 0.2s;">
                                            <span class="group-item-name" style="font-weight: 600; color: #2c3e50;"><?php echo htmlspecialchars($grp['group_name']); ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Deadline</label>
                        <input type="date" name="deadline" required>
                    </div>

                    <!-- 🌟 DYNAMIC INSTRUCTION BUILDER 🌟 -->
                    <div class="form-group">
                        <label>Task Instructions</label>
                        <div id="instructionList" style="display: flex; flex-direction: column; gap: 10px; margin-bottom: 10px;">
                            <!-- Default first instruction block -->
                            <div class="instruction-item" style="display: flex; gap: 10px; align-items: center;">
                                <input type="text" class="instruction-input" placeholder="e.g., Step 1: Initialize the project repository" required style="flex: 1; padding: 12px; border: 1px solid #bdc3c7; border-radius: 8px; font-family: inherit;">
                            </div>
                        </div>
                        
                        <button type="button" id="addInstructionBtn" style="background: #f8f9fa; color: #2c3e50; padding: 10px; border: 2px dashed #bdc3c7; border-radius: 8px; cursor: pointer; font-size: 0.95rem; width: 100%; font-weight: bold; transition: 0.2s;">
                            + Add Another Instruction Step
                        </button>
                        
                        <input type="hidden" name="description" id="finalDescription">
                    </div>

                    <button type="submit">Assign Task</button>
                </form>
            </section>

            <section class="dashboard-card" style="grid-column: 1 / -1;">
                <h2>Task Board</h2>
                <?php if (empty($tasks)): ?>
                    <div class="empty-state"><span style="font-size: 3rem;">🎉</span><p style="margin-top: 15px;">No active tasks!</p></div>
                <?php else: ?>
                    <div class="task-board">
                        <?php foreach($tasks as $task): ?>
                            <div class="task-card">
                                <div class="task-header">
                                    <h3 class="task-title"><?php echo htmlspecialchars($task['title']); ?></h3>
                                    <?php 
                                        $display_status = strtoupper($task['status']);
                                        if ($task['status'] === 'submitted') $display_status = 'PENDING GRADING';
                                        if ($task['status'] === 'completed') $display_status = 'GRADED';
                                    ?>
                                    <span class="status-badge badge-<?php echo $task['status']; ?>"><?php echo $display_status; ?></span>
                                </div>
                                <div class="task-meta">
                                    <span><strong>Assigned to:</strong> <?php echo htmlspecialchars($task['first_name'] . ' ' . $task['last_name']); ?></span>
                                    <span><strong>Deadline:</strong> <?php echo date('M d, Y', strtotime($task['deadline'])); ?></span>
                                </div>
                                <p class="task-desc"><?php echo nl2br(htmlspecialchars($task['description'])); ?></p>
                                <?php if ($task['status'] === 'submitted'): ?>
                                    <form action="../../controllers/AdminController.php" method="POST">
                                        <input type="hidden" name="action" value="approve_task"><input type="hidden" name="task_id" value="<?php echo $task['id']; ?>">
                                        <button type="submit" class="approve-btn">Mark as Graded</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>

    <!-- 🌟 NEW SUCCESS POP-UP MODAL 🌟 -->
    <div id="successModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(3px); z-index: 9999; align-items: center; justify-content: center;">
        <div style="background: white; padding: 40px; border-radius: 16px; text-align: center; max-width: 400px; width: 90%; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1); animation: popIn 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);">
            <div style="font-size: 4rem; margin-bottom: 10px; line-height: 1;">✅</div>
            <h2 style="color: #0f172a; margin-bottom: 10px; font-size: 1.5rem;">Success!</h2>
            <p id="successMessageText" style="color: #64748b; margin-bottom: 25px; font-size: 1.05rem;"></p>
            <button id="closeSuccessBtn" style="background: #10b981; color: white; border: none; padding: 12px 25px; border-radius: 8px; font-size: 1.05rem; cursor: pointer; font-weight: bold; width: 100%; transition: 0.2s;">Okay</button>
        </div>
    </div>

    <script>
        // --- RADIO BUTTON TOGGLE LOGIC ---
        function toggleAssignType() {
            const type = document.querySelector('input[name="assign_type"]:checked').value;
            const internArea = document.getElementById('internSelectionArea');
            const groupArea = document.getElementById('groupSelectionArea');
            const labelInterns = document.getElementById('labelTypeInterns');
            const labelGroup = document.getElementById('labelTypeGroup');

            if (type === 'interns') {
                internArea.style.display = 'block';
                groupArea.style.display = 'none';
                labelInterns.style.background = '#f9f9f9';
                labelGroup.style.background = 'white';
                document.getElementById('selectedGroupId').value = "";
                document.getElementById('openGroupSearchModal').innerText = "-- Select a Group --";
                document.getElementById('openGroupSearchModal').style.borderColor = "#bdc3c7";
            } else {
                internArea.style.display = 'none';
                groupArea.style.display = 'block';
                labelInterns.style.background = 'white';
                labelGroup.style.background = '#f9f9f9';
                document.querySelectorAll('input[name="intern_ids[]"]').forEach(cb => cb.checked = false);
                document.getElementById('openTaskModal').innerText = "-- Select Interns --";
                document.getElementById('openTaskModal').style.borderColor = "#bdc3c7";
            }
        }

        // --- TASK MODAL: INTERNS ---
        const taskModal = document.getElementById('taskInternModal');
        const openTaskBtn = document.getElementById('openTaskModal');
        const closeTaskIcon = document.getElementById('closeTaskIcon');
        const doneTaskBtn = document.getElementById('doneTaskBtn');
        const taskSearch = document.getElementById('taskInternSearch');

        openTaskBtn.addEventListener('click', () => taskModal.style.display = 'flex');
        function closeTaskModal() {
            taskModal.style.display = 'none';
            const selectedCount = document.querySelectorAll('input[name="intern_ids[]"]:checked').length;
            if (selectedCount === 0) {
                openTaskBtn.innerText = "-- Select Interns --";
                openTaskBtn.style.borderColor = "#bdc3c7";
            } else {
                openTaskBtn.innerText = selectedCount + " Interns Selected";
                openTaskBtn.style.borderColor = "#2ecc71";
            }
        }
        closeTaskIcon.addEventListener('click', closeTaskModal);
        doneTaskBtn.addEventListener('click', closeTaskModal);
        taskSearch.addEventListener('keyup', function() {
            const filter = this.value.toLowerCase();
            document.querySelectorAll('.task-checkbox-item').forEach(label => {
                label.style.display = label.querySelector('.task-name-label').innerText.toLowerCase().includes(filter) ? 'flex' : 'none';
            });
        });

        // --- TASK MODAL: GROUPS ---
        const taskGroupModal = document.getElementById('taskGroupModal');
        const openGroupSearchBtn = document.getElementById('openGroupSearchModal');
        const closeGroupSearchIcon = document.getElementById('closeGroupSearchIcon');
        const groupSearchInput = document.getElementById('groupSearchInput');

        openGroupSearchBtn.addEventListener('click', () => taskGroupModal.style.display = 'flex');
        closeGroupSearchIcon.addEventListener('click', () => taskGroupModal.style.display = 'none');

        function selectGroup(id, name) {
            document.getElementById('selectedGroupId').value = id;
            openGroupSearchBtn.innerText = "Selected Group: " + name;
            openGroupSearchBtn.style.borderColor = "#2ecc71";
            taskGroupModal.style.display = 'none';
        }

        groupSearchInput.addEventListener('keyup', function() {
            const filter = this.value.toLowerCase();
            document.querySelectorAll('.group-search-item').forEach(item => {
                item.style.display = item.querySelector('.group-item-name').innerText.toLowerCase().includes(filter) ? 'block' : 'none';
            });
        });

        // --- GROUP CREATION MODAL ---
        const groupCreateModal = document.getElementById('groupInternModal');
        const openGroupCreateBtn = document.getElementById('openGroupModal');
        const closeGroupCreateIcon = document.getElementById('closeGroupIcon');
        const doneGroupBtn = document.getElementById('doneGroupBtn');
        const groupCreateSearch = document.getElementById('groupInternSearch');

        openGroupCreateBtn.addEventListener('click', () => groupCreateModal.style.display = 'flex');
        function closeGroupCreateModal() {
            groupCreateModal.style.display = 'none';
            const selectedCount = document.querySelectorAll('input[name="group_intern_ids[]"]:checked').length;
            openGroupCreateBtn.innerText = selectedCount === 0 ? "-- Select Interns --" : selectedCount + " Members Selected";
            openGroupCreateBtn.style.borderColor = selectedCount > 0 ? "#3498db" : "#bdc3c7";
        }
        closeGroupCreateIcon.addEventListener('click', closeGroupCreateModal);
        doneGroupBtn.addEventListener('click', closeGroupCreateModal);
        groupCreateSearch.addEventListener('keyup', function() {
            const filter = this.value.toLowerCase();
            document.querySelectorAll('.group-checkbox-item').forEach(label => {
                label.style.display = label.querySelector('.group-name-label').innerText.toLowerCase().includes(filter) ? 'flex' : 'none';
            });
        });

        // 🌟 DYNAMIC INSTRUCTION BUILDER LOGIC 🌟
        document.getElementById('addInstructionBtn').addEventListener('click', function() {
            const list = document.getElementById('instructionList');
            
            const div = document.createElement('div');
            div.className = 'instruction-item';
            div.style.cssText = 'display: flex; gap: 10px; align-items: center; margin-top: 5px;';
            
            const input = document.createElement('input');
            input.type = 'text';
            input.className = 'instruction-input';
            input.placeholder = 'Next instruction step...';
            input.required = true;
            input.style.cssText = 'flex: 1; padding: 12px; border: 1px solid #bdc3c7; border-radius: 8px; font-family: inherit; transition: 0.2s;';
            input.onfocus = function() { this.style.borderColor = '#2ecc71'; };
            input.onblur = function() { this.style.borderColor = '#bdc3c7'; };
            
            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.title = 'Delete Instruction';
            delBtn.innerHTML = '🗑️';
            delBtn.style.cssText = 'background: #fee2e2; color: #dc2626; border: 1px solid #fecaca; border-radius: 8px; width: 42px; height: 42px; cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; transition: 0.2s; padding: 0;';
            delBtn.onmouseover = function() { this.style.background = '#fecaca'; };
            delBtn.onmouseout = function() { this.style.background = '#fee2e2'; };
            delBtn.onclick = function() { div.remove(); };
            
            div.appendChild(input);
            div.appendChild(delBtn);
            list.appendChild(div);
        });

        const addBtn = document.getElementById('addInstructionBtn');
        addBtn.onmouseover = function() { this.style.background = '#e2e8f0'; this.style.borderColor = '#94a3b8'; };
        addBtn.onmouseout = function() { this.style.background = '#f8f9fa'; this.style.borderColor = '#bdc3c7'; };

        // COMPILE INSTRUCTIONS ON FORM SUBMIT
        document.getElementById('assignTaskForm').addEventListener('submit', function(e) {
            const inputs = document.querySelectorAll('.instruction-input');
            let compiledDescription = '';
            
            inputs.forEach((inp, index) => {
                if(inp.value.trim() !== '') {
                    compiledDescription += `${index + 1}. ${inp.value.trim()}\n`;
                }
            });
            
            document.getElementById('finalDescription').value = compiledDescription.trim();
        });

        // 🌟 SUCCESS MODAL LOGIC 🌟
        <?php if(isset($_GET['success'])): ?>
        document.addEventListener("DOMContentLoaded", function() {
            const successModal = document.getElementById('successModal');
            const msgText = document.getElementById('successMessageText');
            const closeSuccessBtn = document.getElementById('closeSuccessBtn');
            
            // Set message and show modal
            msgText.textContent = "<?php echo addslashes($_GET['success']); ?>";
            successModal.style.display = 'flex';
            
            // Function to close modal and clean URL
            function closeAndClean() {
                successModal.style.display = 'none';
                // Remove ?success=... from the URL bar without reloading the page
                const cleanUrl = window.location.protocol + "//" + window.location.host + window.location.pathname;
                window.history.replaceState({path: cleanUrl}, '', cleanUrl);
            }

            // Close when clicking Okay button
            closeSuccessBtn.addEventListener('click', closeAndClean);
            
            // Close when clicking outside the modal content
            window.addEventListener('click', function(event) {
                if (event.target == successModal) {
                    closeAndClean();
                }
            });
        });
        <?php endif; ?>
    </script>
</body>
</html>