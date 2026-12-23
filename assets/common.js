document.addEventListener('click',event=>{
  const back=event.target.closest('[data-history-back]');
  if(back){history.back();return;}
  const print=event.target.closest('[data-print]');
  if(print)window.print();
});
document.addEventListener('submit',event=>{
  const message=event.target.dataset.confirm;
  if(message&&!window.confirm(message))event.preventDefault();
});
document.addEventListener('change',event=>{
  if(event.target.matches('[data-auto-submit]'))event.target.form.submit();
});

const sidebarToggle = document.querySelector('[data-sidebar-toggle]');
if (sidebarToggle) {
  function setSidebarCollapsed(collapsed) {
    document.body.classList.toggle('dt-sidebar-collapsed', collapsed);
    sidebarToggle.setAttribute('aria-expanded', String(!collapsed));
    sidebarToggle.title = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
    sidebarToggle.setAttribute('aria-label', sidebarToggle.title);
    sidebarToggle.textContent = String.fromCodePoint(collapsed ? 8250 : 8249);
  }
  try {
    setSidebarCollapsed(localStorage.getItem('dt-sidebar-collapsed') === 'true');
  } catch {}
  sidebarToggle.addEventListener('click', () => {
    const collapsed = !document.body.classList.contains('dt-sidebar-collapsed');
    setSidebarCollapsed(collapsed);
    try {
      localStorage.setItem('dt-sidebar-collapsed', String(collapsed));
    } catch {}
  });
}
