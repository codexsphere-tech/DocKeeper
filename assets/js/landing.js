/* DocKeeper landing page — vanilla JS only. */

document.addEventListener('DOMContentLoaded', () => {
  /* Current year (PHP already renders it; this is a graceful fallback). */
  document.querySelectorAll('[data-current-year]').forEach((node) => {
    node.textContent = String(new Date().getFullYear());
  });

  /* Mobile navigation. */
  const navToggle = document.querySelector('[data-nav-toggle]');
  const siteNav = document.querySelector('.site-nav');

  if (navToggle && siteNav) {
    const closeNav = () => {
      siteNav.classList.remove('is-open');
      navToggle.setAttribute('aria-expanded', 'false');
    };

    navToggle.addEventListener('click', () => {
      const isOpen = siteNav.classList.toggle('is-open');
      navToggle.setAttribute('aria-expanded', String(isOpen));
    });

    siteNav.addEventListener('click', (event) => {
      if (event.target.closest('a')) {
        closeNav();
      }
    });

    document.addEventListener('click', (event) => {
      if (!siteNav.contains(event.target) && !navToggle.contains(event.target)) {
        closeNav();
      }
    });
  }

  /* Conceptual workflow tabs. */
  const tabs = Array.from(document.querySelectorAll('[data-workflow-tab]'));
  const panels = Array.from(document.querySelectorAll('[data-workflow-panel]'));

  const activateStep = (step) => {
    tabs.forEach((tab) => {
      const active = tab.dataset.workflowTab === step;
      tab.setAttribute('aria-selected', String(active));
      tab.tabIndex = active ? 0 : -1;
    });

    panels.forEach((panel) => {
      panel.hidden = panel.dataset.workflowPanel !== step;
    });
  };

  tabs.forEach((tab, index) => {
    tab.addEventListener('click', () => activateStep(tab.dataset.workflowTab));
    tab.addEventListener('keydown', (event) => {
      if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') {
        return;
      }

      event.preventDefault();
      const direction = event.key === 'ArrowRight' ? 1 : -1;
      const next = tabs[(index + direction + tabs.length) % tabs.length];
      activateStep(next.dataset.workflowTab);
      next.focus();
    });
  });

  if (tabs.length > 0) {
    activateStep(tabs[0].dataset.workflowTab);
  }

  /* Privacy drawer. */
  const drawer = document.getElementById('privacy-drawer');
  const backdrop = document.querySelector('[data-privacy-backdrop]');
  const openers = Array.from(document.querySelectorAll('[data-privacy-open]'));
  const closers = Array.from(document.querySelectorAll('[data-privacy-close]'));
  let lastFocused = null;

  const openPrivacy = () => {
    if (!drawer || !backdrop) return;
    lastFocused = document.activeElement;
    drawer.hidden = false;
    backdrop.hidden = false;
    document.body.classList.add('drawer-open');
    drawer.querySelector('[data-privacy-close]')?.focus();
  };

  const closePrivacy = () => {
    if (!drawer || !backdrop || drawer.hidden) return;
    drawer.hidden = true;
    backdrop.hidden = true;
    document.body.classList.remove('drawer-open');
    lastFocused?.focus();
  };

  openers.forEach((opener) => opener.addEventListener('click', openPrivacy));
  closers.forEach((closer) => closer.addEventListener('click', closePrivacy));
  backdrop?.addEventListener('click', closePrivacy);

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      closePrivacy();
      closeNav?.();
    }
  });

  /* Support form. */
  const form = document.querySelector('[data-support-form]');

  if (form) {
    const status = form.querySelector('[data-form-status]');
    const submitButton = form.querySelector('[data-submit-button]');
    const submitLabel = form.querySelector('[data-submit-label]');
    const originalLabel = submitLabel?.textContent || 'Send message';

    const setStatus = (message, kind) => {
      if (!status) return;
      status.textContent = message || '';
      status.classList.remove('is-success', 'is-error');
      if (kind) {
        status.classList.add(kind === 'success' ? 'is-success' : 'is-error');
      }
    };

    const valueOf = (name) => {
      const field = form.elements.namedItem(name);
      return field && typeof field.value === 'string' ? field.value.trim() : '';
    };

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      setStatus('', '');

      const payload = {
        support_token: form.dataset.token || '',
        name: valueOf('name'),
        email: valueOf('email'),
        subject: valueOf('subject'),
        message: valueOf('message'),
      };

      if (submitButton) submitButton.disabled = true;
      if (submitLabel) submitLabel.textContent = 'Sending…';

      try {
        const response = await fetch(form.dataset.endpoint || '/dockeeper/send-email.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
          },
          credentials: 'same-origin',
          body: JSON.stringify(payload),
        });

        let data = {};
        try {
          data = await response.json();
        } catch (_) {
          data = {};
        }

        if (!response.ok || data.status === 'error') {
          throw new Error(data.message || 'Your message could not be sent. Please try again.');
        }

        setStatus(data.message || 'Thanks — your message is on its way.', 'success');
        form.reset();
      } catch (error) {
        setStatus(error.message || 'Something went wrong. Please try again.', 'error');
      } finally {
        if (submitButton) submitButton.disabled = false;
        if (submitLabel) submitLabel.textContent = originalLabel;
      }
    });
  }
});
