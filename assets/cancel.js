(() => {
  'use strict';
  const root = document.querySelector('[data-cancel]');
  const token = new URLSearchParams(location.hash.slice(1)).get('key');
  const action = root.querySelector('button');
  const message = root.querySelector('[role=status]');
  const title = root.querySelector('h1');
  if (!/^[a-f0-9]{64}$/.test(token || '')) {
    message.textContent = 'This link is incomplete. Open the full link in your confirmation email.';
    return;
  }
  action.hidden = false;
  action.addEventListener('click', async () => {
    action.disabled = true;
    try {
      const result = await fetch(root.dataset.cancel, {
        method: 'POST', credentials: 'omit',
        headers: {'Content-Type': 'application/json', 'X-BookFlow': '1'},
        body: JSON.stringify({token})
      });
      if (!result.ok && result.status !== 410) throw new Error();
      const data = await result.json();
      history.replaceState(null, '', location.pathname + location.search);
      title.textContent = result.ok ? 'Session cancelled' : 'Link unavailable';
      message.textContent = data.message;
      action.hidden = true;
      title.focus();
    } catch {
      message.textContent = 'We could not confirm the result. Check your connection and try again.';
      action.disabled = false;
    }
  });
})();
