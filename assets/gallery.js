// Enhance photo links with an accessible native dialog only when the page includes one.
const dialog = document.querySelector('.photo-viewer');
const dialogImage = dialog?.querySelector('.photo-viewer-image');
const dialogCaption = dialog?.querySelector('.photo-viewer-caption');

if (dialog instanceof HTMLDialogElement && dialogImage instanceof HTMLImageElement && dialogCaption instanceof HTMLElement) {
  // Copy each clicked thumbnail's source and caption into the enlarged-photo dialog.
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
  // Clicking the backdrop closes the dialog; internal dialog content does not.
  dialog.addEventListener('click', (event) => {
    if (event.target === dialog) {
      dialog.close();
    }
  });
  // Clear the dialog image and text after closing so stale content cannot flash on reuse.
  dialog.addEventListener('close', () => {
    dialogImage.removeAttribute('src');
    dialogImage.alt = '';
    dialogCaption.textContent = '';
  });
}
