(function () {
  function openProModal(event) {
    if (event) {
      event.preventDefault();
    }

    const overlay = document.getElementById('proModalOverlay');

    if (!overlay) {
      window.location.href = 'pay.php';
      return;
    }

    overlay.classList.add('show');
    overlay.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
  }

  function closeProModal() {
    const overlay = document.getElementById('proModalOverlay');

    if (!overlay) {
      return;
    }

    overlay.classList.remove('show');
    overlay.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
  }

  function initProModal() {
    const overlay = document.getElementById('proModalOverlay');
    const closeBtn = document.getElementById('proModalClose');
    const laterBtn = document.getElementById('proModalLater');

    document.querySelectorAll('[data-pro-modal], .js-pro-modal').forEach(function (trigger) {
      trigger.addEventListener('click', openProModal);
    });

    if (closeBtn) {
      closeBtn.addEventListener('click', closeProModal);
    }

    if (laterBtn) {
      laterBtn.addEventListener('click', closeProModal);
    }

    if (overlay) {
      overlay.addEventListener('click', function (event) {
        if (event.target === overlay) {
          closeProModal();
        }
      });
    }

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') {
        closeProModal();
      }
    });

    window.JobulanceProModal = {
      open: openProModal,
      close: closeProModal
    };
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initProModal);
  } else {
    initProModal();
  }
})();