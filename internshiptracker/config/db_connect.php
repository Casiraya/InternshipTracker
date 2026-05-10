<?php
// config/db_connect.php

// 1. Database Credentials
$host = 'localhost'; // Since you are using XAMPP, the server is your own computer
$dbname = 'internship_tracker'; // The exact name of the database you just created
$username = 'root'; // The default XAMPP username
$password = ''; // The default XAMPP password is an empty string

// 2. Establishing the Connection
try {
    // We use PDO (PHP Data Objects) because it is the most secure way to connect
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    
    // Set PDO to throw exceptions if there is an error, making debugging much easier
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Optional: You can uncomment the line below just to test if it connects, 
    // but be sure to comment it out again before building the rest of the site!
    // echo "Connected successfully!";

} catch(PDOException $e) {
    // If the connection fails, this stops the page and shows the error
    die("ERROR: Could not connect to the database. " . $e->getMessage());
}
?>