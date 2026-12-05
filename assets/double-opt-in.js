/**
 * Kirby Double Opt-in: sends the forms in the background, confirms a
 * confirmation link and asks for a manage link as soon as the page loads.
 * Link scanners fetch the page but run no JavaScript, so they never
 * confirm and never trigger a mail.
 * Without JavaScript the form posts normally and the confirmation shows
 * a button; this script only enhances those flows.
 */
(function () {
  'use strict';

  function init(root) {
    var form = root.querySelector('form.doi-form');
    var confirmation = root.querySelector('form[data-doi-confirm]');
    var auto = root.querySelector('form[data-doi-auto]');
    var status = root.querySelector('.doi-status');

    if (!status || !window.fetch || !window.FormData || root.hasAttribute('data-doi-ready')) {
      return;
    }

    root.setAttribute('data-doi-ready', '');

    if (confirmation) {
      confirm(root, confirmation, status);
    }

    if (auto) {
      request(root, auto, status);
    }

    if (!form) {
      return;
    }

    initCaptcha(form);

    // The browser has validated the fields when this event fires
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      send(root, form, status, event.submitter);
    });
  }

  function send(root, form, status, submitter) {
    var buttons = form.querySelectorAll('button');

    if (form.getAttribute('aria-busy') === 'true') {
      return;
    }

    form.setAttribute('aria-busy', 'true');
    setDisabled(buttons, true);

    post(form, submitter)
      .then(function (data) {
        form.removeAttribute('aria-busy');
        setDisabled(buttons, false);
        show(root, form, status, data);
      });
  }

  function setDisabled(buttons, disabled) {
    Array.prototype.forEach.call(buttons, function (button) {
      button.disabled = disabled;
    });
  }

  // A link request from a page opened with ?email=: sent once on load
  function request(root, form, status) {
    setStatus(root, status, 'manage-sending', form.getAttribute('data-doi-busy'));

    post(form)
      .then(function (data) {
        setStatus(root, status, data.state, data.message);
        form.parentNode.removeChild(form);
        status.focus({ preventScroll: true });

        // A reload shows the message instead of asking again
        if (data.ok && window.history && window.URL) {
          var url = new URL(window.location.href);
          url.searchParams.set('doi', data.state);
          window.history.replaceState(null, '', url.toString());
        }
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

  function post(form, submitter) {
    var body = new FormData(form);

    // The pressed button (Save or Unsubscribe) is not part of FormData(form)
    if (submitter && submitter.name) {
      body.append(submitter.name, submitter.value);
    }

    return fetch(form.action, {
      method: 'POST',
      body: body,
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

    // The manage form stays usable; unsubscribing clears its ticks
    if (data.ok && form.hasAttribute('data-doi-keep')) {
      if (data.state === 'unsubscribed') {
        Array.prototype.forEach.call(form.querySelectorAll('input[type="checkbox"]'), function (box) {
          box.checked = false;
        });
      }

      status.focus();
      return;
    }

    // Done, or the manage link expired: only the message stays
    if (data.ok || data.state === 'manage-expired') {
      form.parentNode.removeChild(form);
      status.focus();
      return;
    }

    // A captcha counts once: every answer that did not go through needs a new one
    resetCaptcha(form);

    Object.keys(errors).forEach(function (name) {
      var control = name === 'lists' ? form.querySelector('.doi-lists') : name === 'captcha' ? captchaControl(form) : form.elements[name];

      if (!control || !control.id) {
        return;
      }

      var message = document.createElement('p');
      message.className = 'doi-error';
      message.id = control.id + '-error';
      message.textContent = errors[name];

      // Inside the fieldset or the ALTCHA wrapper, or after the input in its field wrapper
      if (control.tagName === 'FIELDSET' || control.hasAttribute('data-doi-captcha')) {
        control.appendChild(message);
      } else {
        control.parentNode.appendChild(message);
      }

      control.setAttribute('aria-invalid', 'true');
      control.setAttribute('aria-describedby', message.id);

      if (!first) {
        first = control.tagName === 'FIELDSET' ? control.querySelector('input') : control.hasAttribute('data-doi-captcha') ? null : control;
      }
    });

    (first || status).focus();
  }

  // The image captcha gets a button for a new picture; it needs this script
  function initCaptcha(form) {
    var reload = form.querySelector('[data-doi-captcha-reload]');

    if (!reload) {
      return;
    }

    reload.hidden = false;
    reload.addEventListener('click', function () {
      newPicture(form);
      form.elements.doi_captcha.focus();
    });
  }

  function newPicture(form) {
    var image = form.querySelector('[data-doi-captcha-src]');

    if (image) {
      image.src = image.getAttribute('data-doi-captcha-src') + '?t=' + Date.now();
    }

    if (form.elements.doi_captcha) {
      form.elements.doi_captcha.value = '';
    }
  }

  function resetCaptcha(form) {
    var widget = form.querySelector('altcha-widget');

    newPicture(form);

    if (widget && typeof widget.reset === 'function') {
      widget.reset();
    }
  }

  // The text field of the image captcha, or the wrapper of the ALTCHA widget
  function captchaControl(form) {
    var wrapper = form.querySelector('[data-doi-captcha]');

    if (!wrapper) {
      return null;
    }

    return wrapper.getAttribute('data-doi-captcha') === 'image' ? form.elements.doi_captcha : wrapper;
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
