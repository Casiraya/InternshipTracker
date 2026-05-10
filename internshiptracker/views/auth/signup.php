<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Sign Up | InternTrack</title>
    <link rel="stylesheet" href="../../assets/css/signup.css?v=<?php echo time(); ?>">
</head>
<body>

    <div class="auth-container">
        
        <div style="text-align: left; margin-bottom: 20px;">
            <a href="../../index.php" style="display: inline-flex; align-items: center; gap: 5px; color: #64748b; text-decoration: none; font-size: 0.9rem; font-weight: 600; transition: 0.2s;" onmouseover="this.style.color='#059669'" onmouseout="this.style.color='#64748b'">
                &larr; Back to Home
            </a>
        </div>

        <div class="brand-logo">InternTrack</div>
        <h2>Create an Account</h2>
        <p class="auth-subtitle">Join the platform to track your practicum progress.</p>
        
        <!-- AJAX Error Container -->
        <div id="signupError" class="error-msg"></div>

        <!-- Changed from standard form to AJAX driven form -->
        <form id="signupForm">

            <div class="form-row">
                <div class="form-group">
                    <label for="first_name">First Name</label>
                    <input type="text" name="first_name" id="first_name" placeholder="e.g. Johan" required>
                </div>

                <div class="form-group">
                    <label for="last_name">Last Name</label>
                    <input type="text" name="last_name" id="last_name" placeholder="e.g. Doe" required>
                </div>
            </div>

            <div class="form-group">
                <label for="id_number">ID Number</label>
                <input type="text" name="id_number" id="id_number" placeholder="e.g. 2026-0001" required>
            </div>

            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" name="email" id="email" placeholder="Enter your email" required>
            </div>

            <div class="form-group">
                <label for="password">Create Password</label>
                <input type="password" name="password" id="password" placeholder="••••••••" required minlength="6">
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <input type="password" name="confirm_password" id="confirm_password" placeholder="••••••••" required minlength="6">
            </div>

            <button type="submit" id="btnSubmit">Sign Up</button>
        </form>
        
        <div class="auth-footer">
            Already have an account? <a href="login.php">Log in here</a>
        </div>
        
    </div>

    <!-- 🌟 OTP VERIFICATION MODAL 🌟 -->
    <div class="modal-overlay" id="otpModal">
        <div class="modal-content">
            <h2 style="color: #0f172a; margin-bottom: 10px;">Verify Your Email</h2>
            <p style="color: #64748b; font-size: 0.9rem; margin-bottom: 20px;">We've sent a 6-digit code to <br><b id="displayEmail" style="color: #0f172a;"></b></p>
            
            <div id="otpError" class="error-msg"></div>

            <div class="otp-container" id="otpInputs">
                <input type="text" maxlength="1" class="otp-box">
                <input type="text" maxlength="1" class="otp-box">
                <input type="text" maxlength="1" class="otp-box">
                <input type="text" maxlength="1" class="otp-box">
                <input type="text" maxlength="1" class="otp-box">
                <input type="text" maxlength="1" class="otp-box">
            </div>

            <div class="timer-text" id="validityTimer">Code expires in 05:00</div>

            <!-- Note: Reused your signup button styling for the verify button -->
            <button id="btnVerifyOTP" onclick="verifyOTP()" style="width: 100%; padding: 12px; background: #059669; color: white; border: none; border-radius: 8px; font-weight: bold; font-size: 1rem; cursor: pointer;">Verify & Complete Signup</button>

            <div class="resend-text">
                Didn't receive the code? <br>
                <button class="resend-btn" id="btnResend" onclick="resendOTP()" disabled>Resend Code (30s)</button>
            </div>
        </div>
    </div>

    <!-- 🌟 JAVASCRIPT LOGIC 🌟 -->
    <script>
        const signupForm = document.getElementById('signupForm');
        const otpModal = document.getElementById('otpModal');
        const otpInputs = document.querySelectorAll('.otp-box');
        
        let validityInterval, resendInterval;

        // 1. Handle Smooth OTP Input UX (Auto-advance to next box)
        otpInputs.forEach((input, index) => {
            input.addEventListener('input', (e) => {
                if(e.target.value.match(/^[0-9]$/)) { // Only allow numbers
                    if(index < otpInputs.length - 1) otpInputs[index + 1].focus();
                } else {
                    e.target.value = ''; // clear if not number
                }
            });
            input.addEventListener('keydown', (e) => {
                if(e.key === 'Backspace' && e.target.value === '' && index > 0) {
                    otpInputs[index - 1].focus();
                }
            });
        });

        // 2. Handle Initial Signup Submission via AJAX
        signupForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            
            // Basic Confirm Password Validation
            const password = document.getElementById('password').value;
            const confirm = document.getElementById('confirm_password').value;
            if (password !== confirm) {
                document.getElementById('signupError').innerText = "Passwords do not match!";
                document.getElementById('signupError').style.display = 'block';
                return;
            }

            document.getElementById('btnSubmit').disabled = true;
            document.getElementById('btnSubmit').innerText = 'Sending Code...';
            document.getElementById('signupError').style.display = 'none';

            const formData = new FormData();
            formData.append('action', 'init_signup');
            formData.append('first_name', document.getElementById('first_name').value);
            formData.append('last_name', document.getElementById('last_name').value);
            formData.append('id_number', document.getElementById('id_number').value);
            formData.append('email', document.getElementById('email').value);
            formData.append('password', password);

            try {
                const response = await fetch('../../controllers/AuthController.php', { method: 'POST', body: formData });
                const data = await response.json();

                if (data.success) {
                    document.getElementById('displayEmail').innerText = document.getElementById('email').value;
                    otpModal.style.display = 'flex';
                    startTimers();
                } else {
                    document.getElementById('signupError').innerText = data.error;
                    document.getElementById('signupError').style.display = 'block';
                }
            } catch (err) {
                document.getElementById('signupError').innerText = 'A server error occurred. Try again.';
                document.getElementById('signupError').style.display = 'block';
            } finally {
                document.getElementById('btnSubmit').disabled = false;
                document.getElementById('btnSubmit').innerText = 'Sign Up';
            }
        });

        // 3. Verify OTP Function
        async function verifyOTP() {
            let otpCode = '';
            otpInputs.forEach(input => otpCode += input.value);

            if (otpCode.length < 6) {
                document.getElementById('otpError').innerText = "Please enter all 6 digits.";
                document.getElementById('otpError').style.display = 'block';
                return;
            }

            document.getElementById('btnVerifyOTP').disabled = true;
            document.getElementById('btnVerifyOTP').innerText = 'Verifying...';

            const formData = new FormData();
            formData.append('action', 'verify_otp');
            formData.append('otp', otpCode);

            try {
                const response = await fetch('../../controllers/AuthController.php', { method: 'POST', body: formData });
                const data = await response.json();

                if (data.success) {
                    window.location.href = '../intern/intern_dashboard.php'; // Redirect to dashboard!
                } else {
                    document.getElementById('otpError').innerText = data.error;
                    document.getElementById('otpError').style.display = 'block';
                    document.getElementById('btnVerifyOTP').disabled = false;
                    document.getElementById('btnVerifyOTP').innerText = 'Verify & Complete Signup';
                }
            } catch (err) {
                document.getElementById('otpError').innerText = 'A server error occurred.';
                document.getElementById('otpError').style.display = 'block';
                document.getElementById('btnVerifyOTP').disabled = false;
                document.getElementById('btnVerifyOTP').innerText = 'Verify & Complete Signup';
            }
        }

        // 4. Resend OTP Function
        async function resendOTP() {
            document.getElementById('btnResend').disabled = true;
            document.getElementById('btnResend').innerText = 'Sending...';

            const formData = new FormData();
            formData.append('action', 'resend_otp');
            
            try {
                const response = await fetch('../../controllers/AuthController.php', { method: 'POST', body: formData });
                const data = await response.json();

                if (data.success) {
                    document.getElementById('otpError').style.display = 'none';
                    otpInputs.forEach(input => input.value = ''); // Clear inputs
                    otpInputs[0].focus();
                    startTimers(); // Restart both timers
                } else {
                    document.getElementById('otpError').innerText = "Failed to resend code.";
                    document.getElementById('otpError').style.display = 'block';
                }
            } catch (err) {
                document.getElementById('otpError').innerText = "Server error while resending.";
                document.getElementById('otpError').style.display = 'block';
            }
        }

        // 5. Timer Logic (5 Mins Validity & 30s Resend)
        function startTimers() {
            clearInterval(validityInterval);
            clearInterval(resendInterval);

            let validityTime = 300; // 5 minutes in seconds
            let resendCooldown = 30; // 30 seconds

            // 5 Minute Countdown
            validityInterval = setInterval(() => {
                validityTime--;
                let m = Math.floor(validityTime / 60).toString().padStart(2, '0');
                let s = (validityTime % 60).toString().padStart(2, '0');
                document.getElementById('validityTimer').innerText = `Code expires in ${m}:${s}`;
                
                if (validityTime <= 0) {
                    clearInterval(validityInterval);
                    document.getElementById('validityTimer').innerText = "Code has expired. Please resend.";
                    document.getElementById('validityTimer').style.color = '#dc2626';
                } else {
                    document.getElementById('validityTimer').style.color = '#059669';
                }
            }, 1000);

            // 30 Second Resend Cooldown
            const btnResend = document.getElementById('btnResend');
            btnResend.disabled = true;
            btnResend.style.color = '#94a3b8';
            resendInterval = setInterval(() => {
                resendCooldown--;
                btnResend.innerText = `Resend Code (${resendCooldown}s)`;
                
                if (resendCooldown <= 0) {
                    clearInterval(resendInterval);
                    btnResend.disabled = false;
                    btnResend.style.color = '#10b981';
                    btnResend.innerText = "Resend Code";
                }
            }, 1000);
        }
    </script>
</body>
</html>