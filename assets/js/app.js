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

    // ---------- Study sessions: add/edit form ----------
    const sessionForm = document.getElementById('sessionForm');
    if (sessionForm) {
        sessionForm.addEventListener('submit', function (event) {
            let valid = true;

            const title   = document.getElementById('session_title');
            const subject = document.getElementById('session_subject');
            const date    = document.getElementById('session_date');
            const start   = document.getElementById('session_start');
            const end     = document.getElementById('session_end');
            const endMsg  = document.getElementById('endTimeFeedback');

            clearInvalid([title, subject, date, start, end]);

            if (title.value.trim() === '') {
                title.classList.add('is-invalid');
                valid = false;
            }
            if (subject.value === '') {
                subject.classList.add('is-invalid');
                valid = false;
            }
            if (date.value === '') {
                date.classList.add('is-invalid');
                valid = false;
            }
            if (start.value === '') {
                start.classList.add('is-invalid');
                valid = false;
            }

            if (end.value === '') {
                endMsg.textContent = 'Choose an end time.';
                end.classList.add('is-invalid');
                valid = false;
            } else if (start.value !== '' && end.value <= start.value) {
                // "HH:MM" string gulo sothik kromei tulona kora jay
                endMsg.textContent = 'End time must be after start time.';
                end.classList.add('is-invalid');
                valid = false;
            }

            if (!valid) {
                event.preventDefault();
            }
        });
    }

    // ---------- Study sessions: delete confirmation ----------
    document.querySelectorAll('.delete-session-form').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!confirm('Are you sure you want to delete this study session?')) {
                event.preventDefault();
            }
        });
    });

    // =====================================================
    //  AJAX (Fetch): assignment status change and delete
    // =====================================================
    const csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const baseUrl   = (document.querySelector('meta[name="base-url"]') || {}).content || '';

    // Ekta chhoto message (success/error) dekhay, kichukkhon por nijei sore jay
    function showToast(message, type) {
        let area = document.getElementById('toastArea');
        if (!area) {
            area = document.createElement('div');
            area.id = 'toastArea';
            document.body.appendChild(area);
        }

        const box = document.createElement('div');
        box.className = 'alert alert-' + type + ' shadow-sm mb-2';
        box.setAttribute('role', 'alert');
        box.textContent = message;          // textContent: user er lekha HTML hishebe chalbe na
        area.appendChild(box);

        setTimeout(function () { box.remove(); }, 3500);
    }

    // API te request pathay, vul hole Error throw kore
    async function apiPost(payload) {
        const response = await fetch(baseUrl + '/api/assignments.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify(payload)
        });

        let data = null;
        try {
            data = await response.json();
        } catch (e) {
            // Server JSON na pathale (jemon crash hole)
        }

        if (!response.ok || !data || !data.success) {
            throw new Error((data && data.message) || 'Something went wrong, try again.');
        }
        return data;
    }

    // Overdue badge dekhabo naki lukabo
    function refreshOverdue(row, status) {
        const table = document.getElementById('assignmentsTable');
        const badge = row.querySelector('.overdue-badge');
        if (!table || !badge) return;

        const today = table.dataset.today;
        const due   = row.dataset.due;
        const isOverdue = status !== 'completed' && due < today;
        badge.classList.toggle('d-none', !isOverdue);
    }

    // ----- Status change -----
    document.querySelectorAll('.js-status-select').forEach(function (select) {
        select.addEventListener('change', async function () {
            const row       = select.closest('tr');
            const spinner   = row.querySelector('.js-row-spinner');
            const newStatus = select.value;

            select.disabled = true;
            spinner.classList.remove('d-none');     // loading shuru

            try {
                await apiPost({
                    action: 'update_status',
                    id: parseInt(select.dataset.id, 10),
                    status: newStatus
                });
                select.dataset.original = newStatus;
                refreshOverdue(row, newStatus);
                showToast('Status updated.', 'success');
            } catch (error) {
                select.value = select.dataset.original;   // age er value e ferot
                showToast(error.message, 'danger');
            } finally {
                select.disabled = false;
                spinner.classList.add('d-none');          // loading shesh
            }
        });
    });

    // ----- Delete -----
    document.querySelectorAll('.delete-assignment-form').forEach(function (form) {
        form.addEventListener('submit', async function (event) {
            event.preventDefault();      // normal form submit bondho

            if (!confirm('Are you sure you want to delete this assignment?')) {
                return;
            }

            const row    = form.closest('tr');
            const button = form.querySelector('button');
            const id     = parseInt(form.querySelector('input[name="id"]').value, 10);
            const label  = button.textContent;

            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span>';
            row.classList.add('row-busy');

            try {
                await apiPost({ action: 'delete', id: id });

                row.classList.remove('row-busy');
                row.classList.add('row-removing');          // dhire dhire mile jabe
                setTimeout(function () {
                    row.remove();
                    // Sob row shesh hole page reload (khali message ar count thik dekhate)
                    if (!document.querySelector('#assignmentsTable tbody tr')) {
                        window.location.reload();
                    }
                }, 400);
                showToast('Assignment deleted.', 'success');
            } catch (error) {
                row.classList.remove('row-busy');
                button.disabled = false;
                button.textContent = label;
                showToast(error.message, 'danger');
            }
        });
    });
});