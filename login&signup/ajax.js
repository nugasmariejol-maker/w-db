$(document).ready(function() {
    // LOGIN
    $('#loginForm').submit(function(e) {
        e.preventDefault();
        
        var email = $('#loginEmail').val();
        var password = $('#loginPassword').val();

        $.ajax({
            url: 'api.php?action=login',
            type: 'POST',
            data: {
                email: email,
                password: password
            },
            success: function(response) {
                response = response.trim();
                // simple handling for admin vs normal user
                if (response === "admin") {
                    alert("Admin login successful!");
                    window.location.href = "dashboard.php";
                } else if (response === "success") {
                    alert("Login successful!");
                    window.location.href = "user.html";
                } else {
                    alert("Invalid email or password");
                }
            },
            error: function() {
                alert("Connection error. Please try again.");
            }
        });
    });

    // SIGNUP
    $('#signupForm').submit(function(e) {
        e.preventDefault();
        
        // Get form data
        var formData = {
            firstname: $('#firstName').val().trim(),
            lastname: $('#lastName').val().trim(),
            phone: $('#phone').val().trim(),
            birthdate: $('#birthday').val().trim(),
            suffix: $('#suffix').val().trim(),
            email: $('#signupEmail').val().trim(),
            password: $('#password').val(),
            gender: $('input[name="gender"]:checked').val() || ''
        };

        $.ajax({
            url: 'api.php?action=signup',
            type: 'POST',
            data: formData,
            success: function(responseText) {
                console.log('Server response:', responseText);
                var response = responseText.trim();

                if (response === "success") {
                    alert(" Registration successful! You can now log in.");
                    $('#signupForm')[0].reset();
                    showLogin(); // Switch to login page
                } else if (response === "exists") {
                    alert(" This email is already registered. Please use another one.");
                } else {
                    alert(" Registration failed. Please try again.");
                }
            },
            error: function() {
                alert(" Connection error. Please check your internet connection and try again.");
            }
        });
    });
});
