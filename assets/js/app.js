document.addEventListener('DOMContentLoaded', function () {

    const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    // Kono field er "invalid" chinho muche felo
    function clearInvalid(fields) {
        fields.forEach(function (field) {
            field.classList.remove('is-invalid');
        });
    }

    // ---------- Signup form ----------
    const signupForm = document.getElementById('signupForm');
    if (signupForm) {
        signupForm.addEventListener('submit', function (event) {
            let valid = true;

            const name = document.getElementById('name');
            const email = document.getElementById('email');
            const password = document.getElementById('password');
            const confirm = document.getElementById('confirm_password');

            clearInvalid([name, email, password, confirm]);

            if (name.value.trim().length < 2) {
                name.classList.add('is-invalid');
                valid = false;
            }
            if (!emailPattern.test(email.value.trim())) {
                email.classList.add('is-invalid');
                valid = false;
            }
            if (password.value.length < 8) {
                password.classList.add('is-invalid');
                valid = false;
            }
            if (confirm.value !== password.value || confirm.value === '') {
                confirm.classList.add('is-invalid');
                valid = false;
            }

            if (!valid) {
                event.preventDefault();
            }
        });
    }

    // ---------- Login form ----------
    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        loginForm.addEventListener('submit', function (event) {
            let valid = true;

            const email = document.getElementById('email');
            const password = document.getElementById('password');

            clearInvalid([email, password]);

            if (email.value.trim() === '') {
                email.classList.add('is-invalid');
                valid = false;
            }
            if (password.value === '') {
                password.classList.add('is-invalid');
                valid = false;
            }

            if (!valid) {
                event.preventDefault();
            }
        });
    }

    // ---------- Profile: edit info form ----------
    const profileForm = document.getElementById('profileForm');
    if (profileForm) {
        profileForm.addEventListener('submit', function (event) {
            let valid = true;

            const name = document.getElementById('profile_name');
            const email = document.getElementById('profile_email');

            clearInvalid([name, email]);

            if (name.value.trim().length < 2) {
                name.classList.add('is-invalid');
                valid = false;
            }
            if (!emailPattern.test(email.value.trim())) {
                email.classList.add('is-invalid');
                valid = false;
            }

            if (!valid) {
                event.preventDefault();
            }
        });
    }

    // ---------- Profile: change password form ----------
    const passwordForm = document.getElementById('passwordForm');
    if (passwordForm) {
        passwordForm.addEventListener('submit', function (event) {
            let valid = true;

            const current = document.getElementById('current_password');
            const newPass = document.getElementById('new_password');
            const confirm = document.getElementById('confirm_new_password');

            clearInvalid([current, newPass, confirm]);

            if (current.value === '') {
                current.classList.add('is-invalid');
                valid = false;
            }
            if (newPass.value.length < 8) {
                newPass.classList.add('is-invalid');
                valid = false;
            }
            if (confirm.value !== newPass.value || confirm.value === '') {
                confirm.classList.add('is-invalid');
                valid = false;
            }

            if (!valid) {
                event.preventDefault();
            }
        });
    }
    
    // ---------- Subjects: add/edit form ----------
    const subjectForm = document.getElementById('subjectForm');
    if (subjectForm) {
        subjectForm.addEventListener('submit', function (event) {
            const name = document.getElementById('subject_name');
            clearInvalid([name]);

            if (name.value.trim() === '') {
                name.classList.add('is-invalid');
                event.preventDefault();
            }
        });
    }

    // ---------- Subjects: delete confirmation ----------
    document.querySelectorAll('.delete-form').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!confirm('Are you sure you want to delete this subject?')) {
                event.preventDefault();
            }
        });
    });
    
    // ---------- Assignments: add/edit form ----------
    const assignmentForm = document.getElementById('assignmentForm');
    if (assignmentForm) {
        assignmentForm.addEventListener('submit', function (event) {
            let valid = true;

            const title = document.getElementById('title');
            const subject = document.getElementById('subject_id');
            const dueDate = document.getElementById('due_date');

            clearInvalid([title, subject, dueDate]);

            if (title.value.trim() === '') {
                title.classList.add('is-invalid');
                valid = false;
            }
            if (subject.value === '') {
                subject.classList.add('is-invalid');
                valid = false;
            }
            if (dueDate.value === '') {
                dueDate.classList.add('is-invalid');
                valid = false;
            }

            if (!valid) {
                event.preventDefault();
            }
        });
    }

    // ---------- Assignments: delete confirmation ----------
    document.querySelectorAll('.delete-assignment-form').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!confirm('Are you sure you want to delete this assignment?')) {
                event.preventDefault();
            }
        });
    });
});