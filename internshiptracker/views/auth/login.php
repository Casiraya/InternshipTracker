<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Log In | InternTrack</title>
    <link rel="stylesheet" href="../../assets/css/login.css?v=<?php echo time(); ?>">
</head>
<body>

    <div class="auth-container">
        
        <div style="text-align: left; margin-bottom: 20px;">
            <a href="../../index.php" style="display: inline-flex; align-items: center; gap: 5px; color: #64748b; text-decoration: none; font-size: 0.9rem; font-weight: 600; transition: 0.2s;" onmouseover="this.style.color='#059669'" onmouseout="this.style.color='#64748b'">
                &larr; Back to Home
            </a>
        </div>

        <div class="brand-logo">InternTrack</div>
        <h2>Log In</h2>
        <p class="auth-subtitle">Welcome back! Please enter your details.</p>
        
        <?php if(isset($_GET['success'])): ?>
            <p style="color: green;"><?php echo htmlspecialchars($_GET['success']); ?></p>
        <?php endif; ?>

        <?php if(isset($_GET['error'])): ?>
            <p style="color: red;"><?php echo htmlspecialchars($_GET['error']); ?></p>
        <?php endif; ?>

        <form action="../../controllers/AuthController.php" method="POST">
            <input type="hidden" name="action" value="login">

            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" name="email" id="email" placeholder="Enter your email" required>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" name="password" id="password" placeholder="••••••••" required>
            </div>

            <button type="submit">Log In</button>
        </form>
        
        <div class="auth-footer">
            Don't have an account? <a href="signup.php">Sign up here</a>
        </div>
        
    </div>

</body>
</html>