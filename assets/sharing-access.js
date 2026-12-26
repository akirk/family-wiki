(() => {
 document.querySelectorAll('[data-sharing-access]').forEach(form => {
  const expiresAt = Number(form.dataset.sharingExpires) * 1000;
  const notice = form.querySelector('[data-sharing-expired]');
  if (!Number.isFinite(expiresAt) || !notice) return;
  let expired = false;
  let timer;
  const checkAge = () => {
   clearTimeout(timer);
   expired = expired || Date.now() >= expiresAt;
   if (expired) {
    form.querySelectorAll('input[type="password"], button[type="submit"]').forEach(control => { control.disabled = true; });
    notice.hidden = false;
   } else {
    timer = setTimeout(checkAge, Math.min(expiresAt - Date.now(), 2147483647));
   }
   return expired;
  };
  form.addEventListener('submit', event => { if (checkAge()) event.preventDefault(); });
  form.addEventListener('focusin', checkAge);
  window.addEventListener('pageshow', checkAge);
  window.addEventListener('focus', checkAge);
  document.addEventListener('visibilitychange', checkAge);
  checkAge();
 });
})();
