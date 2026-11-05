/**
 * Kirby Double Opt-in: sends the signup form in the background, and
 * confirms a confirmation link as soon as the page loads. Link scanners
 * fetch the page but run no JavaScript, so they never confirm.
 * Without JavaScript the form posts normally and the confirmation shows
 * a button; this script only enhances those flows.
 */
(function () {
  'use strict';

  function init(root) {
    var form = root.querySelector('form.doi-form');
    var confirmation = root.querySelector('form[data-doi-confirm]');
    var status = root.querySelector('.doi-status');

    if (!status || !window.fetch || !window.FormData || root.hasAttribute('data-doi-ready')) {
      return;
    }

    root.setAttribute('data-doi-ready', '');

    if (confirmation) {
      confirm(root, confirmation, status);
    }

    if (!form) {
      return;
    }

    // The browser has validated the fields when this event fires
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      send(root, form, status);
    });
  }

  function send(root, form, status) {
    var button = form.querySelector('[type="submit"]');

    if (form.getAttribute('aria-busy') === 'true') {
      return;
    }

    form.setAttribute('aria-busy', 'true');

    if (button) {
      button.disabled = true;
    }

    post(form)
      .then(function (data) {
        form.removeAttribute('aria-busy');

        if (button) {
          button.disabled = false;
        }

        show(root, form, status, data);
      });
  }

  function confirm(root, form, status) {
    setStatus(root, status, 'confirming', root.getAttribute('data-doi-confirming'));

    post(form)
      .then(function (data) {
        setStatus(root, status, data.state, data.message);
        form.parentNode.removeChild(form);
        status.focus({ preventScroll: true });

        // Drop the token from the address, so a reload shows the result
        // instead of trying again; a failed attempt keeps it for a retry
        if (data.state !== 'failed' && window.history && window.URL) {
          var url = new URL(window.location.href);
          url.searchParams.delete('doi_confirm');
          url.searchParams.set('doi', data.state);
          window.history.replaceState(null, '', url.toString());
        }
      });
  }

  function post(form) {
    return fetch(form.action, {
      method: 'POST',
      body: new FormData(form),
      headers: { Accept: 'application/json' },
      credentials: 'same-origin'
    })
      .then(function (response) {
        return response.json();
      })
      .catch(function () {
        // Network error or no JSON: report it like a failed attempt
        return { ok: false, state: 'failed', errors: {} };
      });
  }

  function setStatus(root, status, state, message) {
    status.className = 'doi-status doi-status--' + state;
    status.textContent = message || root.getAttribute('data-doi-failed') || '';
  }

  function show(root, form, status, data) {
    var errors = data.errors || {};
    var first = null;

    clearErrors(form);

    setStatus(root, status, data.state, data.message);

    // Done: only the message stays
    if (data.ok) {
      form.parentNode.removeChild(form);
      status.focus();
      return;
    }

    Object.keys(errors).forEach(function (name) {
      var control = name === 'lists' ? form.querySelector('.doi-lists') : form.elements[name];

      if (!control || !control.id) {
        return;
      }

      var message = document.createElement('p');
      message.className = 'doi-error';
      message.id = control.id + '-error';
      message.textContent = errors[name];

      // Inside the fieldset, or after the input in its field wrapper
      if (control.tagName === 'FIELDSET') {
        control.appendChild(message);
      } else {
        control.parentNode.appendChild(message);
      }

      control.setAttribute('aria-invalid', 'true');
      control.setAttribute('aria-describedby', message.id);

      if (!first) {
        first = control.tagName === 'FIELDSET' ? control.querySelector('input') : control;
      }
    });

    (first || status).focus();
  }

  function clearErrors(form) {
    Array.prototype.forEach.call(form.querySelectorAll('.doi-error'), function (node) {
      node.parentNode.removeChild(node);
    });

    Array.prototype.forEach.call(form.querySelectorAll('[aria-invalid]'), function (node) {
      node.removeAttribute('aria-invalid');
      node.removeAttribute('aria-describedby');
    });
  }

  Array.prototype.forEach.call(document.querySelectorAll('[data-doi]'), init);
})();
