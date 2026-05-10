<?php
// controllers/AbsenceChecker.php

function calculateRecentAbsences($pdo) {
    try {
        // 1. Get yesterday's date and find out what day of the week it was (e.g., 'mon', 'tue')
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $day_of_week = strtolower(date('D', strtotime('-1 day'))); // Returns 'mon', 'tue', etc.

        // 2. Fetch all interns and their schedules
        $sql = "SELECT u.id as user_id, s.$day_of_week as shift_time 
                FROM Users u 
                JOIN Schedules s ON u.id = s.user_id 
                WHERE u.role = 'intern'";
        $stmt = $pdo->query($sql);
        $interns = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // 3. Loop through each intern to check if they missed yesterday
        foreach ($interns as $intern) {
            $user_id = $intern['user_id'];
            $shift = $intern['shift_time'];

            // If their schedule for yesterday says anything OTHER than 'Off', they were supposed to work
            if ($shift !== 'Off' && !empty(trim($shift))) {
                
                // Check if they clocked in yesterday
                $log_check = $pdo->prepare("SELECT id FROM AttendanceLogs WHERE user_id = ? AND DATE(clock_in_time) = ?");
                $log_check->execute([$user_id, $yesterday]);
                
                if ($log_check->rowCount() == 0) {
                    // THEY WERE ABSENT! Let's save it to the Absences table.
                    // The "INSERT IGNORE" ensures we don't accidentally give them 2 absences for the same day if the page is refreshed.
                    $absent_stmt = $pdo->prepare("INSERT IGNORE INTO Absences (user_id, absent_date) VALUES (?, ?)");
                    $absent_stmt->execute([$user_id, $yesterday]);
                }
            }
        }
    } catch(PDOException $e) {
        // Silently fail if there's a DB issue so it doesn't break the dashboard
        error_log("Absence Checker Error: " . $e->getMessage());
    }
}
?>