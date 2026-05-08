// login-script-db.js — unified login + signup logic

function switchToSignUp() {
  document.getElementById('loginForm').style.display = 'none';
  document.getElementById('signupForm').style.display = 'block';
  document.getElementById('welcomeLogin').style.display = 'none';
  document.getElementById('welcomeSignup').style.display = 'block';
  clearLoginErrors();
}

function switchToLogin() {
  document.getElementById('loginForm').style.display = 'block';
  document.getElementById('signupForm').style.display = 'none';
  document.getElementById('welcomeLogin').style.display = 'block';
  document.getElementById('welcomeSignup').style.display = 'none';
  clearSignupErrors();
}

function togglePass(inputId, iconId) {
  const inp = document.getElementById(inputId);
  const icon = document.getElementById(iconId);
  const show = inp.type === 'password';
  inp.type = show ? 'text' : 'password';
  icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
}

function isValidEmail(v) {
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v);
}

function showErr(inputId, errId, msg) {
  const inp = document.getElementById(inputId);
  if (inp) inp.classList.add('is-invalid');
  const el = document.getElementById(errId);
  if (el) { el.textContent = msg; el.style.display = 'block'; }
}

function clearErr(inputId, errId) {
  const inp = document.getElementById(inputId);
  if (inp) inp.classList.remove('is-invalid');
  const el = document.getElementById(errId);
  if (el) { el.textContent = ''; el.style.display = 'none'; }
}

function clearLoginErrors() {
  clearErr('login-email', 'login-email-error');
  clearErr('login-password', 'login-pass-error');
}

function clearSignupErrors() {
  clearErr('reg-name',       'reg-name-error');
  clearErr('reg-student-id', 'reg-student-id-error');
  clearErr('reg-email',      'reg-email-error');
  clearErr('reg-department', 'reg-dept-error');
  clearErr('reg-course',     'reg-course-error');
  clearErr('reg-password',   'reg-pass-error');
}

function setLoading(btnId, spinnerId, textId, msg) {
  document.getElementById(btnId).disabled = true;
  document.getElementById(spinnerId).style.display = 'inline-block';
  document.getElementById(textId).textContent = msg;
}

function resetLoading(btnId, spinnerId, textId, msg) {
  document.getElementById(btnId).disabled = false;
  document.getElementById(spinnerId).style.display = 'none';
  document.getElementById(textId).textContent = msg;
}

function showToast(msg) {
  document.getElementById('toast-msg').textContent = msg;
  const toast = new bootstrap.Toast(document.getElementById('appToast'));
  toast.show();
}

async function handleLogin() {
  clearLoginErrors();
  const email = document.getElementById('login-email').value.trim();
  const pass  = document.getElementById('login-password').value;
  let valid = true;

  if (!isValidEmail(email)) {
    showErr('login-email', 'login-email-error', 'Valid email required');
    valid = false;
  }
  if (!pass) {
    showErr('login-password', 'login-pass-error', 'Password required');
    valid = false;
  }
  if (!valid) return;

  const fd = new FormData();
  fd.append('action', 'login');
  fd.append('email', email);
  fd.append('password', pass);

  setLoading('loginBtn', 'login-spinner', 'login-btn-text', 'Logging in...');
  try {
    const res    = await fetch('login-backend.php', { method: 'POST', body: fd });
    const result = await res.json();
    if (result.success) {
      window.location.href = result.redirect || 'student/student.php';
    } else {
      showErr('login-email', 'login-email-error', result.message || 'Login failed');
    }
  } catch (e) {
    showErr('login-email', 'login-email-error', 'Network error');
  }
  resetLoading('loginBtn', 'login-spinner', 'login-btn-text', 'Log In');
}

async function handleSignUp() {
  clearSignupErrors();

  const name      = document.getElementById('reg-name')?.value.trim()       || '';
  const studentId = document.getElementById('reg-student-id')?.value.trim() || '';
  const email     = document.getElementById('reg-email')?.value.trim()      || '';
  const deptId    = document.getElementById('reg-department')?.value        || '';
  const courseId  = document.getElementById('reg-course')?.value            || '';
  const yearLevel = document.getElementById('reg-year-level')?.value        || '';
  const pass      = document.getElementById('reg-password')?.value          || '';

  let valid = true;

  if (!name) {
    showErr('reg-name', 'reg-name-error', 'Full name required');
    valid = false;
  }
  if (!studentId) {
    showErr('reg-student-id', 'reg-student-id-error', 'Student ID is required');
    valid = false;
  }
  if (!isValidEmail(email)) {
    showErr('reg-email', 'reg-email-error', 'Valid email required');
    valid = false;
  }
  if (!deptId) {
    showErr('reg-department', 'reg-dept-error', 'Please select your department');
    valid = false;
  }
  if (!courseId) {
    showErr('reg-course', 'reg-course-error', 'Please select your course');
    valid = false;
  }
  if (pass.length < 6) {
    showErr('reg-password', 'reg-pass-error', 'Password must be at least 6 characters');
    valid = false;
  }
  if (!valid) return;

  const fd = new FormData();
  fd.append('action',        'signup');
  fd.append('name',          name);
  fd.append('student_id',    studentId);
  fd.append('email',         email);
  fd.append('department_id', deptId);
  fd.append('course_id',     courseId);
  if (yearLevel) fd.append('year_level', yearLevel);
  fd.append('password', pass);

  setLoading('signupBtn', 'signup-spinner', 'signup-btn-text', 'Creating...');
  try {
    const res    = await fetch('login-backend.php', { method: 'POST', body: fd });
    const result = await res.json();
    if (result.success) {
      showToast('Account created! Please log in.');
      // Clear all fields
      ['reg-name','reg-student-id','reg-email','reg-password'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
      });
      const dept = document.getElementById('reg-department');
      if (dept) dept.value = '';
      const course = document.getElementById('reg-course');
      if (course) course.innerHTML = '<option value="">Course / Program * (select department first)</option>';
      const yr = document.getElementById('reg-year-level');
      if (yr) yr.value = '';

      setTimeout(() => switchToLogin(), 1500);
    } else {
      showErr('reg-email', 'reg-email-error', result.message || 'Signup failed');
    }
  } catch (e) {
    showErr('reg-email', 'reg-email-error', 'Network error');
  }
  resetLoading('signupBtn', 'signup-spinner', 'signup-btn-text', 'Sign Up');
}

// Enter key support
document.addEventListener('keydown', e => {
  if (e.key !== 'Enter') return;
  const loginVisible = document.getElementById('loginForm')?.style.display !== 'none';
  if (loginVisible) handleLogin();
  else handleSignUp();
});
