const dialog = document.querySelector('.photo-viewer');
const dialogImage = dialog?.querySelector('.photo-viewer-image');
const dialogCaption = dialog?.querySelector('.photo-viewer-caption');

if (dialog instanceof HTMLDialogElement && dialogImage instanceof HTMLImageElement && dialogCaption instanceof HTMLElement) {
  document.querySelectorAll('.photo-viewer-trigger').forEach((trigger) => {
    trigger.addEventListener('click', (event) => {
      if (!dialog.showModal) {
        return;
      }

      event.preventDefault();
      const link = trigger;
      dialogImage.src = link.href;
      dialogImage.alt = link.dataset.caption ?? '';
      dialogCaption.textContent = link.dataset.caption ?? '';
      dialog.showModal();
    });
  });

  dialog.querySelector('.photo-viewer-close')?.addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', (event) => {
    if (event.target === dialog) {
      dialog.close();
    }
  });
  dialog.addEventListener('close', () => {
    dialogImage.removeAttribute('src');
    dialogImage.alt = '';
    dialogCaption.textContent = '';
  });
}
