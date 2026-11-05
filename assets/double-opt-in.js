/**
 * Kirby Double Opt-in: sends the signup form in the background.
 * Without JavaScript the form posts normally and the page comes back
 * with ?doi=<state>; this script only enhances that flow.
 */
(function () {
  'use strict';

  function init(root) {
    var form = root.querySelector('form.doi-form');
    var status = root.querySelector('.doi-status');

    if (!form || !status || !window.fetch || !window.FormData || root.hasAttribute('data-doi-ready')) {
      return;
    }

    root.setAttribute('data-doi-ready', '');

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

    fetch(form.action, {
      method: 'POST',
      body: new FormData(form),
      headers: { Accept: 'application/json' },
      credentials: 'same-origin'
    })
      .then(function (response) {
        return response.json();
      })
      .catch(function () {
        // Network error or no JSON: report it like a failed signup
        return { ok: false, state: 'failed', errors: {} };
      })
      .then(function (data) {
        form.removeAttribute('aria-busy');

        if (button) {
          button.disabled = false;
        }

        show(root, form, status, data);
      });
  }

  function show(root, form, status, data) {
    var errors = data.errors || {};
    var first = null;

    clearErrors(form);

    status.className = 'doi-status doi-status--' + data.state;
    status.textContent = data.message || root.getAttribute('data-doi-failed') || '';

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
