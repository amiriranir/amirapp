const modal = document.getElementById('modal');
const loginBtn = document.getElementById('loginBtn');
const closeBtn = document.getElementById('closeModal');
if (loginBtn && modal) loginBtn.addEventListener('click', () => modal.classList.add('show'));
if (closeBtn && modal) closeBtn.addEventListener('click', () => modal.classList.remove('show'));
if (modal) modal.addEventListener('click', e => { if (e.target === modal) modal.classList.remove('show'); });
