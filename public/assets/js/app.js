/*
 * Progressive enhancement only. Every page works without this file: variants are
 * a <select>, and the server handles form submissions and validation.
 * Nothing here computes a price — it only shows what the server already put in
 * the page.
 */
(function () {
    'use strict';

    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    var motionStyles = window.getComputedStyle(document.documentElement);
    var feedbackAnimations = new WeakMap();

    var playFeedback = function (element, frames) {
        if (reduceMotion.matches || !element.animate) {
            return;
        }

        var previous = feedbackAnimations.get(element);

        if (previous) {
            previous.cancel();
        }

        feedbackAnimations.set(element, element.animate(frames, {
            duration: parseFloat(motionStyles.getPropertyValue('--motion-control')),
            easing: motionStyles.getPropertyValue('--motion-enter').trim(),
        }));
    };

    var afterMotion = function (element, callback) {
        var animations = element.getAnimations ? element.getAnimations().filter(function (animation) {
            return animation.effect && Number.isFinite(animation.effect.getComputedTiming().endTime);
        }) : [];

        if (!animations.length) {
            queueMicrotask(callback);
            return;
        }

        // A hidden or detached element can stop ticking before delivering its finish event.
        var remaining = Math.max.apply(null, animations.map(function (animation) {
            return animation.effect.getComputedTiming().endTime - (animation.currentTime || 0);
        }));
        var settle = function () {
            if (timer !== null) {
                window.clearTimeout(timer);
                timer = null;
                callback();
            }
        };
        var timer = window.setTimeout(settle, Math.max(0, remaining) + 50);
        Promise.allSettled(animations.map(function (animation) { return animation.finished; })).then(settle);
    };

    var keepFocusIn = function (event, panel) {
        if (event.key !== 'Tab') {
            return;
        }

        var controls = Array.from(panel.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]'))
            .filter(function (control) { return control.tabIndex >= 0 && control.getClientRects().length && !control.closest('[inert]'); });
        // A radio group's selected option is its stop in the tab order.
        var stops = controls.filter(function (control, index) {
            if (control.type !== 'radio' || !control.name) {
                return true;
            }

            var group = controls.filter(function (option) {
                return option.type === 'radio' && option.name === control.name && option.form === control.form;
            });
            return (group.find(function (option) { return option.checked; }) || group[0]) === controls[index];
        });
        var first = stops[0];
        var last = stops[stops.length - 1];
        var active = document.activeElement;

        if (!panel.contains(active) || (event.shiftKey ? active === first : active === last)) {
            event.preventDefault();
            (event.shiftKey ? last : first)?.focus();
        }
    };

    // A Bangladeshi mobile number as 01XXXXXXXXX, or '' (the server checks it the same way).
    var bdMobile = function (typed) {
        var digits = String(typed || '').replace(/[০-৯]/g, function (d) { return String('০১২৩৪৫৬৭৮৯'.indexOf(d)); }).replace(/\D/g, '');

        if (digits.length === 13 && digits.indexOf('880') === 0) {
            digits = digits.slice(2);
        } else if (digits.length === 10 && digits.charAt(0) === '1') {
            digits = '0' + digits;
        }

        return /^01[3-9]\d{8}$/.test(digits) ? digits : '';
    };

    // Mobile number boxes: Bangla digits become English ones, nothing but digits
    // (and a leading +) can be typed, and a number that is not a Bangladeshi
    // mobile is flagged before the form is sent.
    document.querySelectorAll('input[data-bd-phone]').forEach(function (field) {
        var message = field.getAttribute('data-msg-phone') || '';

        field.addEventListener('input', function () {
            var clean = field.value
                .replace(/[০-৯]/g, function (d) { return String('০১২৩৪৫৬৭৮৯'.indexOf(d)); })
                .replace(/(?!^\+)[^0-9]/g, '');

            if (clean !== field.value) {
                field.value = clean;
            }

            field.setCustomValidity('');
        });

        var check = function () {
            var ok = field.value === '' || bdMobile(field.value) !== '';

            field.setCustomValidity(ok ? '' : message);

            if (ok && field.value !== '') {
                field.value = bdMobile(field.value);
            }
        };

        field.addEventListener('blur', check);
        field.addEventListener('invalid', check);

        if (field.form) {
            field.form.addEventListener('submit', check, true);
        }
    });

    // Product options: show the chosen variant's price and availability.
    var picker = document.querySelector('[data-variants]');

    if (picker) {
        var price = document.getElementById('price');
        var stock = document.getElementById('stock');
        var add = document.getElementById('add');
        var qty = document.getElementById('quantity');

        var sync = function () {
            var option = picker.options[picker.selectedIndex];
            var inStock = option.getAttribute('data-stock') === '1';
            var compare = option.getAttribute('data-compare');

            if (price) {
                price.textContent = '';
                var strong = document.createElement('strong');
                strong.textContent = option.getAttribute('data-price') || '';
                price.appendChild(strong);

                if (compare) {
                    var old = document.createElement('s');
                    old.className = 'muted';
                    old.textContent = ' ' + compare;
                    price.appendChild(old);
                }
            }

            if (stock) {
                var left = parseInt(option.getAttribute('data-qty') || '0', 10);
                var threshold = parseInt(
                    stock.getAttribute('data-threshold') || '5',
                    10,
                );
                var low = inStock && left > 0 && left <= threshold;

                stock.className =
                    'stock ' + (!inStock ? 'out' : low ? 'low' : 'in');
                stock.textContent = !inStock
                    ? stock.getAttribute('data-out') || stock.textContent
                    : low
                      ? (stock.getAttribute('data-low') || '').replace(
                            ':n',
                            String(left),
                        )
                      : stock.getAttribute('data-in') || stock.textContent;
            }

            if (qty) {
                var cap = parseInt(qty.getAttribute('data-max') || '0', 10);
                var available = parseInt(
                    option.getAttribute('data-qty') || '0',
                    10,
                );
                var ceiling = cap > 0 ? Math.min(cap, available) : available;

                if (inStock && ceiling > 0) {
                    qty.max = String(ceiling);
                    if (parseInt(qty.value || '1', 10) > ceiling) {
                        qty.value = String(ceiling);
                    }
                }
            }

            if (add) {
                add.disabled = !inStock;
            }

            // The phone bar's copy of the button and the price follow the same option.
            document.querySelectorAll('[data-add]').forEach(function (button) {
                button.disabled = !inStock;
            });
            document.querySelectorAll('[data-price-mirror]').forEach(function (mirror) {
                mirror.textContent = option.getAttribute('data-price') || '';
            });
        };

        picker.addEventListener('change', sync);
        sync();
    }

    // Quantity − / + (the buttons are hidden until this runs, so without script the field just works).
    document.querySelectorAll('[data-stepper]').forEach(function (stepper) {
        var input = stepper.querySelector('input');

        stepper.querySelectorAll('[data-step]').forEach(function (button) {
            button.hidden = false;
            button.addEventListener('click', function () {
                var min = parseInt(input.min || '1', 10);
                var max = parseInt(input.max || '0', 10);
                var next =
                    (parseInt(input.value || String(min), 10) || min) +
                    parseInt(button.getAttribute('data-step'), 10);

                next = Math.max(min, next);
                input.value = String(max > 0 ? Math.min(max, next) : next);
                // Let whatever watches the field (the live cart) hear it.
                input.dispatchEvent(new Event('change', { bubbles: true }));
            });
        });
    });

    // The form's own CSRF token, for the JSON requests below.
    var csrf = function (scope) {
        var field = (scope || document).querySelector('input[name="_token"]');

        return field ? field.value : '';
    };

    // Ask our own server for fresh figures. Each caller keeps one request in
    // flight at a time: a newer one aborts the older, and an answer that is not
    // the newest is dropped (the sequence number), so a slow early answer can
    // never overwrite a later one.
    var freshFigures = function (state, url, body, done) {
        state.sequence += 1;
        var sequence = state.sequence;

        if (state.controller) {
            state.controller.abort();
        }

        state.controller = window.AbortController ? new AbortController() : null;

        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            signal: state.controller ? state.controller.signal : undefined,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': body._token,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(body),
        })
            .then(function (response) {
                return response
                    .json()
                    .catch(function () {
                        return {};
                    })
                    .then(function (data) {
                        return { ok: response.ok, data: data };
                    });
            })
            .then(function (answer) {
                if (sequence === state.sequence) {
                    done(answer.ok, answer.data);
                }
            })
            .catch(function (error) {
                if (error && error.name === 'AbortError') {
                    return;
                }

                if (sequence === state.sequence) {
                    done(false, {});
                }
            });
    };

    // Cart: every quantity change is saved and priced at once — no Update
    // button. The figures shown are the server's, rendered as the page is.
    var cart = document.querySelector('[data-cart]');

    if (cart && window.fetch) {
        var cartState = { sequence: 0, controller: null };
        var totals = document.querySelector('[data-quote-totals]');
        // The summary's button and the phone bar's: both follow the same state.
        var checkoutLinks = document.querySelectorAll('[data-checkout-link]');
        var pending = 0;

        var setPending = function (busy) {
            pending = Math.max(0, pending + (busy ? 1 : -1));
            cart.setAttribute('aria-busy', pending > 0 ? 'true' : 'false');

            checkoutLinks.forEach(function (checkoutLink) {
                checkoutLink.setAttribute('aria-disabled', pending > 0 ? 'true' : 'false');
                checkoutLink.classList.toggle('is-disabled', pending > 0);
            });
        };

        checkoutLinks.forEach(function (checkoutLink) {
            // Never leave for checkout on figures still being worked out.
            checkoutLink.addEventListener('click', function (event) {
                if (checkoutLink.getAttribute('aria-disabled') === 'true') {
                    event.preventDefault();
                }
            });
        });

        cart.querySelectorAll('form[data-live-qty]').forEach(function (form) {
            var input = form.querySelector('input[name="quantity"]');
            var sku = form.querySelector('input[name="sku"]').value;
            var line = cart.querySelector('[data-line="' + sku + '"]');
            var error = line ? line.querySelector('[data-line-error]') : null;
            var fallback = form.querySelector('[data-qty-fallback]');
            var timer = null;

            if (fallback) {
                fallback.hidden = true;
            }

            var apply = function (ok, data) {
                setPending(false);

                // What the server confirmed, whether it took the change or not.
                if (data.quantity) {
                    input.value = String(data.quantity);
                    input.setAttribute('data-confirmed', String(data.quantity));
                } else if (!ok) {
                    input.value = input.getAttribute('data-confirmed') || input.value;
                }

                if (error) {
                    error.textContent = ok ? '' : data.message || error.getAttribute('data-fallback') || '';
                    error.hidden = ok || !error.textContent;
                }

                Object.keys(data.lines || {}).forEach(function (key) {
                    var row = cart.querySelector('[data-line="' + key + '"]');

                    if (!row) {
                        return;
                    }

                    var unit = row.querySelector('[data-line-unit]');
                    var total = row.querySelector('[data-line-total]');

                    if (unit) {
                        unit.textContent = data.lines[key].unit;
                    }

                    if (total) {
                        total.textContent = data.lines[key].total;
                    }
                });

                if (totals && data.totals_html) {
                    totals.innerHTML = data.totals_html;
                }

                if (data.subtotal) {
                    document.querySelectorAll('[data-cart-subtotal]').forEach(function (el) {
                        el.textContent = data.subtotal;
                    });
                }

                if (data.checkout_blocked !== undefined) {
                    checkoutLinks.forEach(function (checkoutLink) {
                        checkoutLink.classList.toggle('is-blocked', !!data.checkout_blocked);
                        checkoutLink.setAttribute('aria-disabled', data.checkout_blocked ? 'true' : 'false');
                    });
                }
            };

            var save = function () {
                window.clearTimeout(timer);

                var value = parseInt(input.value, 10);

                if (!value || value < 1 || String(value) === input.getAttribute('data-confirmed')) {
                    if (!value || value < 1) {
                        input.value = input.getAttribute('data-confirmed') || '1';
                    }

                    return;
                }

                setPending(true);
                freshFigures(
                    cartState,
                    cart.getAttribute('data-quantity-url'),
                    { _token: csrf(form), sku: sku, quantity: String(value) },
                    apply,
                );
            };

            // Typing: wait for a pause. A button or leaving the field: at once.
            input.addEventListener('input', function () {
                window.clearTimeout(timer);
                timer = window.setTimeout(save, 450);
            });
            input.addEventListener('change', save);

            form.addEventListener('submit', function (event) {
                event.preventDefault();
                save();
            });
        });
    }

    // A picture that cannot be loaded is replaced by its fallback — never a broken-image icon.
    var swapFallback = function (image) {
        var id = image.getAttribute('data-fallback');
        var fallback = id
            ? document.getElementById(id) ||
              image.parentNode.querySelector('.' + id)
            : null;

        if (!fallback) {
            return;
        }

        image.hidden = true;
        fallback.hidden = false;
    };

    document.querySelectorAll('img[data-fallback]').forEach(function (image) {
        image.addEventListener('error', function () {
            swapFallback(image);
        });

        // It may have failed before this script ran.
        if (image.complete && image.naturalWidth === 0) {
            swapFallback(image);
        }
    });

    // Gallery thumbnails swap the large image.
    var hero = document.getElementById('hero-image');
    var galleryLinks = document.querySelectorAll('[data-gallery]');
    var latestImage = 0;

    galleryLinks.forEach(function (link) {
        link.addEventListener('click', function (event) {
            if (!hero) {
                return;
            }

            event.preventDefault();
            if (link.getAttribute('aria-current') === 'true') {
                return;
            }

            var selection = ++latestImage;
            var image = new Image();
            var fallback = document.getElementById(hero.getAttribute('data-fallback'));
            image.src = link.getAttribute('data-gallery');

            galleryLinks.forEach(function (other) { other.removeAttribute('aria-current'); });
            link.setAttribute('aria-current', 'true');

            var display = function () {
                if (selection !== latestImage) {
                    return;
                }

                hero.src = image.src;
                hero.alt = link.getAttribute('data-alt') || '';
                hero.hidden = false;
                fallback.hidden = true;
                playFeedback(hero, [{ opacity: .55 }, { opacity: 1 }]);
            };

            if (image.decode) {
                image.decode().then(display, function () {
                    if (selection === latestImage) {
                        swapFallback(hero);
                    }
                });
            } else {
                display();
            }
        });
    });

    // A second click must not send an order twice.
    // Buttons may sit outside the form and name it with the `form` attribute.
    var submitButtons = function (form) {
        var own = Array.prototype.slice.call(
            form.querySelectorAll('button[type="submit"]'),
        );

        if (form.id) {
            document
                .querySelectorAll(
                    'button[type="submit"][form="' + form.id + '"]',
                )
                .forEach(function (button) {
                    if (own.indexOf(button) === -1) {
                        own.push(button);
                    }
                });
        }

        return own;
    };

    document.querySelectorAll('form[data-once]').forEach(function (form) {
        var labels = new WeakMap();

        form.addEventListener('submit', function (event) {
            // A submit that something else stopped (e.g. a field to fix) sends nothing.
            if (event.defaultPrevented) {
                return;
            }

            submitButtons(form).forEach(function (button) {
                var label = button.querySelector('.co-btn-label');

                button.setAttribute('aria-busy', 'true');

                if (label && button.getAttribute('data-busy')) {
                    labels.set(button, label.textContent);
                    label.textContent = button.getAttribute('data-busy');
                }

                // Disabled on the next tick: disabling inside the submit handler can cancel the submit in some browsers.
                window.setTimeout(function () {
                    button.disabled = true;
                }, 0);
            });
        });

        // Coming back with the browser's Back button must not leave the page locked.
        window.addEventListener('pageshow', function (event) {
            if (!event.persisted) {
                return;
            }

            submitButtons(form).forEach(function (button) {
                var label = button.querySelector('.co-btn-label');

                button.removeAttribute('aria-busy');
                button.disabled = false;

                if (label && labels.has(button)) {
                    label.textContent = labels.get(button);
                }
            });
        });
    });

    // Checkout form: say what is wrong beside the field, before the round trip.
    // Display only: the server validates again and has the last word.
    var checkout = document.querySelector('form[data-checkout]');

    if (checkout) {
        var rules = {
            // A real Bangladeshi mobile: 01, an operator digit 3–9, eight more digits.
            phone: function (value) {
                return bdMobile(value) !== '';
            },
            email: function (value) {
                return value === '' || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
            },
            name: function (value) {
                return value.length >= 2;
            },
        };

        var message = function (field, text) {
            var id = 'err-' + field.id;
            var existing = document.getElementById(id);

            if (!text) {
                if (existing) {
                    existing.remove();
                }

                field.removeAttribute('aria-describedby');
                field.removeAttribute('aria-invalid');

                return;
            }

            if (!existing) {
                existing = document.createElement('p');
                existing.className = 'co-error';
                existing.id = id;
                existing.setAttribute('role', 'alert');
                field.parentNode.appendChild(existing);
            }

            existing.textContent = text;
            field.setAttribute('aria-invalid', 'true');
            field.setAttribute('aria-describedby', id);
        };

        var check = function (field) {
            var value = field.value.trim();
            var rule = rules[field.id];
            var ok = field.required
                ? value !== '' && (!rule || rule(value))
                : !rule || rule(value);

            message(field, ok ? '' : field.getAttribute('data-msg'));
            field.classList.toggle('is-valid', ok && value !== '');

            return ok;
        };

        var fields = checkout.querySelectorAll('input[data-msg]');

        fields.forEach(function (field) {
            field.addEventListener('blur', function () {
                if (field.value !== '' || field.required) {
                    check(field);
                }
            });

            // Once flagged, tell the customer the moment it is fixed.
            field.addEventListener('input', function () {
                if (field.getAttribute('aria-invalid') === 'true') {
                    check(field);
                }
            });
        });

        // Capture phase: runs before the double-submit guard, which respects a cancelled submit.
        checkout.addEventListener(
            'submit',
            function (event) {
                var first = null;

                fields.forEach(function (field) {
                    // A field not on show (city, when the area list fills it) is not the customer's to fix.
                    if (field.closest('[hidden]')) {
                        return;
                    }

                    if (!check(field) && first === null) {
                        first = field;
                    }
                });

                if (first !== null) {
                    event.preventDefault();
                    first.focus({ preventScroll: true });
                    first.scrollIntoView({
                        block: 'center',
                        behavior: reduceMotion.matches ? 'auto' : 'smooth',
                    });
                }
            },
            true,
        );
    }

    // Order summary: always open beside the form on a wide screen, folded
    // away on a phone (where the bar below the page still shows the total).
    var summary = document.querySelector('details[data-summary]');

    if (summary && window.matchMedia) {
        var wide = window.matchMedia('(min-width: 901px)');
        var head = summary.querySelector('summary');

        var fit = function () {
            summary.open = wide.matches;
        };

        head.addEventListener('click', function (event) {
            if (wide.matches) {
                event.preventDefault();
            }
        });

        fit();

        if (wide.addEventListener) {
            wide.addEventListener('change', fit);
        }
    }

    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                event.preventDefault();
            }
        });
    });

    // Gateway choices belong to "Pay online": shown only while it is selected.
    var gatewayBox = document.querySelector('[data-gateways]');

    if (gatewayBox) {
        var syncGateways = function () {
            var online = document.querySelector(
                'input[name="payment_method"][value="online"]',
            );
            gatewayBox.hidden = !(online && online.checked);
        };

        document
            .querySelectorAll('input[name="payment_method"]')
            .forEach(function (radio) {
                radio.addEventListener('change', syncGateways);
            });
        syncGateways();
    }

    // Where the order goes: District, then Area, both searchable, from our own
    // endpoint (which holds the credentials). Required: the area chosen decides
    // the delivery charge. A shop on an older Banij has no such list, and uses
    // the division → district → upazila selects instead.
    var place = document.querySelector('[data-place]');
    var areas = document.querySelector('[data-areas]');

    var placeName = function (item) {
        return (item.name && (item.name[document.documentElement.lang] || item.name.en)) || item.id;
    };

    // Letters and digits only, so "Amin-Bazar" is found by "aminbazar".
    var plainText = function (text) {
        return String(text || '').toLowerCase().replace(/[^\p{L}\p{M}\p{N}]/gu, '');
    };

    /** A text box that finds one of a list: typing, arrow keys, Enter and Escape. */
    var combo = function (root, onChoose) {
        var input = root.querySelector('input');
        var list = root.querySelector('ul');
        var items = [];
        var shown = [];
        var chosen = null;
        var active = -1;
        var waiting = false;

        var close = function () {
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            input.value = chosen ? placeName(chosen) : '';
        };

        var mark = function (index) {
            var options = list.querySelectorAll('[role="option"]');
            active = options.length ? Math.max(0, Math.min(index, options.length - 1)) : -1;
            options.forEach(function (option, at) {
                option.setAttribute('aria-selected', at === active ? 'true' : 'false');
            });

            if (active >= 0) {
                input.setAttribute('aria-activedescendant', options[active].id);
                // Inside the list only: the page itself stays where it is.
                var top = options[active].offsetTop;
                var bottom = top + options[active].offsetHeight;
                if (top < list.scrollTop) {
                    list.scrollTop = top;
                } else if (bottom > list.scrollTop + list.clientHeight) {
                    list.scrollTop = bottom - list.clientHeight;
                }
            }
        };

        var draw = function (term) {
            var wanted = plainText(term);
            shown = wanted === '' ? items : items.filter(function (item) {
                return [item.name && item.name.en, item.name && item.name.bn].concat(item.aliases || []).some(function (word) {
                    return plainText(word).indexOf(wanted) !== -1;
                });
            });

            list.textContent = '';
            shown.forEach(function (item, at) {
                var option = document.createElement('li');
                option.id = list.id + '-' + at;
                option.setAttribute('role', 'option');
                option.textContent = placeName(item);
                list.appendChild(option);
            });

            if (shown.length === 0) {
                var nothing = document.createElement('li');
                nothing.className = 'co-combo-none';
                nothing.textContent = place.getAttribute(waiting ? 'data-loading' : 'data-none');
                list.appendChild(nothing);
            }

            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            mark(wanted === '' && chosen ? shown.indexOf(chosen) : 0);
        };

        var choose = function (item) {
            var changed = item !== chosen;
            chosen = item;
            close();
            if (changed) {
                onChoose(item);
            }
        };

        var open = function () {
            if (list.hidden && !input.disabled) {
                draw('');
                input.select();
            }
        };

        input.addEventListener('click', open);
        input.addEventListener('focus', function () {
            input.select();
        });
        input.addEventListener('input', function () {
            draw(input.value);
        });
        input.addEventListener('blur', close);
        input.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (list.hidden) {
                    open();
                } else {
                    mark(active + (event.key === 'ArrowDown' ? 1 : -1));
                }
            } else if (event.key === 'Enter') {
                // Chooses; never sends the form.
                event.preventDefault();
                if (!list.hidden && shown[active]) {
                    choose(shown[active]);
                } else {
                    open();
                }
            } else if (event.key === 'Escape') {
                close();
            }
        });
        // Before the box loses focus, so the choice is not lost with it.
        list.addEventListener('mousedown', function (event) {
            event.preventDefault();
        });
        list.addEventListener('click', function (event) {
            var option = event.target.closest('[role="option"]');
            if (option) {
                choose(shown[Array.prototype.indexOf.call(list.children, option)]);
            }
        });

        return {
            fill: function (next) {
                items = next;
                waiting = false;
                chosen = null;
                input.value = '';
                input.disabled = next.length === 0;
                input.placeholder = next.length ? place.getAttribute('data-search') : place.getAttribute('data-district-first');
                root.classList.remove('is-loading');
                if (!list.hidden) {
                    draw('');
                }
            },
            wait: function () {
                items = [];
                waiting = true;
                chosen = null;
                input.value = '';
                input.disabled = true;
                input.placeholder = place.getAttribute('data-loading');
                root.classList.add('is-loading');
            },
            set: function (item) {
                chosen = item || null;
                close();
            },
        };
    };

    var readList = function (url) {
        return fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (response) {
                return response.ok ? response.json() : { data: [] };
            })
            .then(function (body) {
                return Array.isArray(body.data) ? body.data : [];
            })
            .catch(function () {
                return [];
            });
    };

    /** District → Area. `districts` is already here; false when it is empty. */
    var startPlace = function (districts) {
        var hidden = document.getElementById('area_id');
        var pathField = document.getElementById('area_path');
        var districtText = document.getElementById('district');
        var cityText = document.getElementById('city');
        var fallback = document.querySelector('[data-area-fallback]');
        var savedArea = hidden.value;
        var savedDistrict = districtText ? districtText.value : '';
        var savedPath = [];
        var district = null;
        var ticket = 0;

        try {
            savedPath = JSON.parse(areas.getAttribute('data-area-path') || '[]') || [];
        } catch (error) {
            savedPath = [];
        }

        var tell = function (area) {
            hidden.value = area ? area.id : '';
            if (pathField) {
                pathField.value = area ? JSON.stringify([district.id, area.id]) : '';
            }
            // The address keeps the names, as the customer read them.
            if (districtText) {
                districtText.value = district ? placeName(district) : '';
            }
            if (cityText) {
                cityText.value = area ? placeName(area) : '';
            }
            hidden.dispatchEvent(new CustomEvent('areachange', { bubbles: true }));
        };

        var areaBox = combo(place.querySelector('[data-combo="area"]'), tell);

        var useDistrict = function (chosen, wanted) {
            var mine = ++ticket;
            district = chosen;
            areaBox.wait();

            return readList('/api/district-areas?district=' + encodeURIComponent(chosen.id)).then(function (list) {
                if (mine !== ticket) {
                    return;
                }

                // Not read: choosing the district again tries again.
                if (list.length === 0) {
                    districtBox.set(null);
                    district = null;
                }

                areaBox.fill(list);

                // An address saved before: the same area, or the one that
                // stands for the place the older list called by another id.
                var same = wanted && list.find(function (area) {
                    return wanted.indexOf(area.id) !== -1 || (area.replaces && wanted.indexOf(area.replaces) !== -1);
                });

                if (same) {
                    areaBox.set(same);
                }

                tell(same || null);
            });
        };

        var districtBox = combo(place.querySelector('[data-combo="district"]'), function (chosen) {
            useDistrict(chosen, null);
            tell(null);
        });

        districtBox.fill(districts);
        areaBox.fill([]);
        place.hidden = false;
        if (fallback) {
            fallback.hidden = true;
        }

        hidden.value = '';
        if (pathField) {
            pathField.value = '';
        }

        var ids = savedPath.concat(savedArea ? [savedArea] : []);
        var before = districts.find(function (item) {
            return ids.indexOf(item.id) !== -1;
        }) || districts.find(function (item) {
            return savedDistrict !== '' && [item.name.en, item.name.bn].concat(item.aliases || []).some(function (word) {
                return plainText(word) === plainText(savedDistrict);
            });
        });

        if (before) {
            districtBox.set(before);
            useDistrict(before, ids);
        }
    };

    var startOlderAreas = function () {
        var selects = areas.querySelectorAll('select');
        var hidden = document.getElementById('area_id');
        var district = document.getElementById('district');
        var city = document.getElementById('city');
        var initialArea = hidden.value;

        // The selects start empty, so a value carried over from a failed
        // submit would name an area the customer cannot see.
        hidden.value = '';

        // The whole path chosen (division, district, upazila), so a saved
        // address can choose the same area again.
        var pathField = document.getElementById('area_path');
        var initialPath = pathField ? pathField.value : '';

        if (pathField) {
            pathField.value = '';
        }

        var fill = function (select, list) {
            while (select.options.length > 1) {
                select.remove(1);
            }

            list.forEach(function (area) {
                var option = document.createElement('option');
                option.value = area.id;
                option.textContent =
                    (area.name &&
                        (area.name[document.documentElement.lang] ||
                            area.name.en)) ||
                    area.id;
                select.appendChild(option);
            });

            select.disabled = list.length === 0;
        };

        // A newer request for the same select supersedes an older, slower one.
        var tickets = new WeakMap();

        var load = function (parent, select) {
            var ticket = (tickets.get(select) || 0) + 1;
            var url =
                '/api/areas' +
                (parent ? '?parent=' + encodeURIComponent(parent) : '');

            tickets.set(select, ticket);
            select.setAttribute('aria-busy', 'true');
            select.parentNode.classList.add('is-loading');

            return fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            })
                .then(function (response) {
                    return response.ok ? response.json() : { data: [] };
                })
                .then(function (body) {
                    if (tickets.get(select) === ticket) {
                        fill(select, body.data || []);
                    }
                })
                .catch(function () {
                    /* the address field still works */
                })
                .then(function () {
                    if (tickets.get(select) === ticket) {
                        select.removeAttribute('aria-busy');
                        select.parentNode.classList.remove('is-loading');
                    }
                });
        };

        // Remember what we typed into a text field ourselves, so a changed
        // selection may replace it but something the customer wrote never is.
        var written = new WeakMap();

        // With the area list in use, city and district are not shown: they simply follow it.
        var fallback = document.querySelector('[data-area-fallback]');

        var suggest = function (field, text) {
            if (field && ((fallback && fallback.hidden) || !field.value || field.value === written.get(field))) {
                field.value = text;
                written.set(field, text);
            }
        };

        var invalidate = function (select) {
            // Cancel any request still in flight for a level below.
            tickets.set(select, (tickets.get(select) || 0) + 1);
            select.removeAttribute('aria-busy');
            select.parentNode.classList.remove('is-loading');
            fill(select, []);
        };

        var selectionVersion = 0;

        var readSelection = function () {
            var path = Array.from(selects, function (select) { return select.value; }).filter(Boolean);
            var districtSelect = selects[1];
            var upazilaSelect = selects[2];
            var districtName = districtSelect.value ? districtSelect.options[districtSelect.selectedIndex].textContent : '';
            var cityName = upazilaSelect.value ? upazilaSelect.options[upazilaSelect.selectedIndex].textContent : districtName;

            hidden.value = path[path.length - 1] || '';
            if (pathField) {
                pathField.value = path.length ? JSON.stringify(path) : '';
            }

            suggest(district, districtName);
            suggest(city, cityName);
            hidden.dispatchEvent(new CustomEvent('areachange', { bubbles: true }));
        };

        selects.forEach(function (select, level) {
            select.addEventListener('change', function () {
                selectionVersion += 1;
                for (var i = level + 1; i < selects.length; i++) {
                    invalidate(selects[i]);
                }

                readSelection();
                if (select.value && selects[level + 1]) {
                    load(select.value, selects[level + 1]);
                }
            });
        });

        var restore = async function (path) {
            var version = selectionVersion;
            for (var level = 0; level < selects.length && level < path.length; level++) {
                var select = selects[level];

                if (version !== selectionVersion) {
                    return;
                }
                if (!Array.from(select.options).some(function (option) { return option.value === path[level]; })) {
                    break;
                }

                select.value = path[level];
                if (selects[level + 1]) {
                    var children = load(select.value, selects[level + 1]);
                    if (level + 1 < path.length) {
                        await children;
                    }
                }
            }

            if (version === selectionVersion) {
                readSelection();
            }
        };

        load('', selects[0]).then(function () {
            if (selects[0].options.length <= 1) {
                hidden.value = initialArea;
                if (pathField) {
                    pathField.value = initialPath;
                }
                if (initialArea) {
                    hidden.dispatchEvent(new CustomEvent('areachange', { bubbles: true }));
                }
                return;
            }

            areas.hidden = false;
            if (fallback) {
                fallback.hidden = true;
            }

            var saved;
            try {
                saved = JSON.parse(areas.getAttribute('data-area-path') || '[]');
            } catch (error) {
                return;
            }

            if (Array.isArray(saved) && saved.length) {
                restore(saved);
            }
        });
    };

    if (place && areas && window.fetch) {
        readList('/api/districts').then(function (districts) {
            if (districts.length) {
                startPlace(districts);
            } else {
                startOlderAreas();
            }
        });
    }

    // Checkout: the delivery charge is the ERP's, for the zone of the area
    // chosen. Every change of area asks for fresh figures;
    // the customer can go on only on a complete, current quote.
    var quoteForm = document.querySelector('form[data-quote-url]');
    var areaField = document.getElementById('area_id');

    if (quoteForm && areaField && window.fetch) {
        var quoteState = { sequence: 0, controller: null };
        var quoteItems = document.querySelector('[data-checkout-items]');
        var quoteTotals = document.querySelector('[data-quote-totals]');
        var quoteNote = document.querySelector('[data-quote-note]');
        var grands = document.querySelectorAll('[data-quote-grand]');
        var offer = quoteForm.querySelector('[name="checkout_offer"]');
        var areaError = document.querySelector('[data-area-error]');
        var checkoutBlock = quoteForm.querySelector('[data-checkout-block]');
        var summaryBox = document.querySelector('.co-summary');
        var ready = false;

        // A coupon is applied by its own button, then sent with every quote.
        // The ERP says whether it is taken; a code it refuses is let go.
        var couponBox = document.querySelector('[data-coupon]');
        var couponField = couponBox ? couponBox.querySelector('[name="coupon_code"]') : null;
        var couponButton = couponBox ? couponBox.querySelector('[data-coupon-apply]') : null;
        var couponRow = couponBox ? couponBox.querySelector('[data-coupon-row]') : null;
        var couponOn = couponBox ? couponBox.querySelector('[data-coupon-on]') : null;
        var couponStatus = couponBox ? couponBox.querySelector('[data-coupon-status]') : null;
        var coupon = { applied: '', refused: '', told: '' };

        // A message as DF Commerce says it: a toast.
        var sayCoupon = function (type, attribute, message) {
            window.sfToast(type, message || (attribute ? couponBox.getAttribute(attribute) : ''));
        };

        var typedCoupon = function () {
            return couponField ? couponField.value.trim().toUpperCase() : '';
        };

        // `saves` is what a taken code takes off: the box gives way to the code.
        var drawCoupon = function (message, isError, saves) {
            var taken = !!saves;
            couponField.readOnly = coupon.applied !== '';
            couponBox.classList.toggle('is-applied', taken);
            couponRow.hidden = taken;
            couponOn.hidden = !taken;
            couponOn.querySelector('[data-coupon-tag]').textContent = taken ? coupon.applied : '';
            couponOn.querySelector('[data-coupon-save]').textContent = taken ? '− ' + saves : '';
            couponStatus.textContent = message || '';
            couponStatus.hidden = !message;
            couponStatus.classList.toggle('is-error', !!isError);
        };

        var answerCoupon = function (ok, data) {
            if (!couponBox || !coupon.applied || !ok) {
                return;
            }

            if (data.coupon) {
                coupon.applied = couponField.value = data.coupon;
                drawCoupon('', false, data.coupon_saves || ' ');

                // Said once, not again with every new price.
                if (coupon.told !== coupon.applied) {
                    coupon.told = coupon.applied;
                    sayCoupon('success', 'data-applied');
                }
            } else {
                coupon.refused = coupon.applied;
                coupon.applied = '';
                coupon.told = '';
                drawCoupon(data.coupon_error || '', true);
                sayCoupon('error', '', data.coupon_error || '');
            }
        };

        var lock = function (locked) {
            submitButtons(quoteForm).forEach(function (button) {
                button.disabled = locked;
                button.setAttribute('aria-disabled', locked ? 'true' : 'false');
            });
        };

        var setBusy = function (busy) {
            if (summaryBox) {
                summaryBox.setAttribute('aria-busy', busy ? 'true' : 'false');
                summaryBox.classList.toggle('is-loading', busy);
            }
        };

        var show = function (ok, data) {
            setBusy(false);
            answerCoupon(ok, data);
            ready = !!(ok && data.ready);
            offer.value = ready ? data.offer : '';

            if (data.totals_html && quoteTotals) {
                quoteTotals.innerHTML = data.totals_html;
            }

            if (data.items_html && quoteItems) {
                quoteItems.innerHTML = data.items_html;
            }

            if (data.note_html !== undefined && data.note_html !== null && quoteNote) {
                quoteNote.innerHTML = data.note_html;
            }

            grands.forEach(function (grand) {
                grand.textContent = data.grand_total || '—';
            });

            if (areaError) {
                areaError.textContent = data.grand_total ? '' : data.message || '';
                areaError.hidden = !areaError.textContent;
            }

            if (checkoutBlock) {
                checkoutBlock.textContent = data.grand_total && !ready ? data.message || '' : '';
                checkoutBlock.hidden = !checkoutBlock.textContent;
            }

            lock(!ready);
        };

        var requote = function () {
            var payment = quoteForm.querySelector('input[name="payment_method"]:checked');
            ready = false;
            offer.value = '';
            lock(true);
            setBusy(true);
            freshFigures(
                quoteState,
                quoteForm.getAttribute('data-quote-url'),
                {
                    _token: csrf(quoteForm),
                    area_id: areaField.value,
                    payment_method: payment ? payment.value : '',
                    coupon_code: coupon.applied,
                    phone: coupon.applied && phoneField ? phoneField.value : '',
                },
                show,
            );
        };

        var phoneField = quoteForm.querySelector('[name="phone"]');

        var applyCoupon = function () {
            coupon.refused = '';
            coupon.applied = typedCoupon();
            drawCoupon('', false);
            requote();
        };

        if (couponBox) {
            couponButton.hidden = false;
            coupon.applied = typedCoupon();
            couponButton.addEventListener('click', function () {
                if (coupon.applied) {
                    return;
                }

                if (typedCoupon()) {
                    applyCoupon();
                } else {
                    sayCoupon('warning', 'data-empty');
                    couponField.focus();
                }
            });
            couponOn.querySelector('[data-coupon-remove]').addEventListener('click', function () {
                coupon.applied = '';
                couponField.value = '';
                coupon.told = '';
                drawCoupon('', false);
                sayCoupon('info', 'data-removed');
                requote();
                couponField.focus();
            });
            couponField.addEventListener('keydown', function (event) {
                // Enter applies the code; it does not place the order.
                if (event.key === 'Enter') {
                    event.preventDefault();

                    if (!coupon.applied && typedCoupon()) {
                        applyCoupon();
                    }
                }
            });

            // A coupon may be limited per customer, who is known by the number.
            if (phoneField) {
                phoneField.addEventListener('change', function () {
                    if (coupon.applied) {
                        requote();
                    }
                });
            }
        }

        areaField.addEventListener('areachange', requote);
        quoteForm.querySelectorAll('input[name="payment_method"]').forEach(function (option) {
            option.addEventListener('change', function () {
                if (areaField.value) {
                    requote();
                }
            });
        });

        // Not without a complete quote, even if a button was re-enabled.
        quoteForm.addEventListener(
            'submit',
            function (event) {
                if (!ready) {
                    event.preventDefault();
                    event.stopImmediatePropagation();

                    if (areaError && !areaField.value) {
                        areaError.textContent = areaError.getAttribute('data-required') || '';
                        areaError.hidden = !areaError.textContent;
                    }
                } else if (couponField && !coupon.applied && typedCoupon()) {
                    // Typed but not applied: try it first. Refused already: leave it out.
                    if (typedCoupon() === coupon.refused) {
                        couponField.value = '';
                    } else {
                        event.preventDefault();
                        event.stopImmediatePropagation();
                        applyCoupon();
                    }
                }
            },
            true,
        );

        lock(true);
    }

    /* ------------------------------------------------------------------
     * Look and feel only below: nothing here changes what a form sends.
     * ------------------------------------------------------------------ */

    // Keep the footer clear of fixed action bars, including when button text wraps.
    var actionBar = document.querySelector('#main .ck-mob-bar, #main .pd-mob-bar');

    if (actionBar && window.ResizeObserver) {
        var reserveActionBar = function () {
            document.body.style.setProperty('--action-bar-height', Math.ceil(actionBar.getBoundingClientRect().height) + 'px');
        };

        reserveActionBar();
        new ResizeObserver(reserveActionBar).observe(actionBar, { box: 'border-box' });
    }

    // Top loading bar while the next page loads.
    var loader = document.getElementById('pageloader');

    var pageSkeleton = document.getElementById('page-skeleton');

    if (loader && pageSkeleton) {
        var loaderFill = loader.firstElementChild;
        var progressKey = 'sf_progress_handoff';
        var loadingStatus = document.getElementById('page-loading-status');
        var pageMain = document.getElementById('main');
        var pageFooter = document.querySelector('footer.ft');
        var skeletonHeader = document.querySelector('.site-header');
        var skeletonBase = new URL(pageSkeleton.dataset.base).pathname.replace(/\/+$/, '');
        var pendingDestination = null;
        var progressTimer;
        var skeletonTimer;
        var loadingTimeout;
        var previousMainState;
        var skeletonPages = {
            '': 'home', products: 'catalogue', category: 'catalogue', search: 'catalogue',
            product: 'product', cart: 'cart', checkout: 'checkout', order: 'order',
            track: 'track', login: 'auth', register: 'register',
            'forgot-password': 'forgot', 'reset-password': 'reset', contact: 'contact'
        };
        var positionSkeleton = function () {
            if (pageSkeleton.hidden || !skeletonHeader) return;
            pageSkeleton.style.setProperty('--skeleton-top', Math.max(0, skeletonHeader.getBoundingClientRect().bottom) + 'px');
        };
        var rememberProgress = function () {
            if (!loader.classList.contains('is-visible') || reduceMotion.matches || loader.clientWidth === 0) return;

            var fraction = loaderFill.getBoundingClientRect().width / loader.clientWidth;
            try {
                window.sessionStorage.setItem(progressKey, JSON.stringify({ time: Date.now(), fraction: fraction }));
            } catch (e) {
                // Navigation still works when storage is unavailable.
            }
        };
        var finishProgress = function () {
            var progress;
            try {
                progress = JSON.parse(window.sessionStorage.getItem(progressKey));
                window.sessionStorage.removeItem(progressKey);
            } catch (e) {
                return;
            }
            if (!progress || reduceMotion.matches || Date.now() - progress.time > 5000 ||
                !Number.isFinite(progress.fraction) || progress.fraction <= 0 || progress.fraction >= 1 ||
                performance.getEntriesByType('navigation')[0]?.type === 'back_forward') return;

            loader.style.setProperty('--navigation-from', progress.fraction);
            loader.classList.add('is-completing');
            afterMotion(loader, function () { loader.classList.remove('is-completing'); });
        };
        var stopLoading = function (event) {
            window.clearTimeout(progressTimer);
            window.clearTimeout(skeletonTimer);
            window.clearTimeout(loadingTimeout);
            pendingDestination = null;
            loader.classList.remove('on', 'is-visible', 'is-completing');
            pageSkeleton.hidden = true;
            pageSkeleton.replaceChildren();
            loadingStatus.textContent = '';

            if (previousMainState) {
                pageMain.inert = previousMainState.inert;
                if (pageFooter) pageFooter.inert = previousMainState.footerInert;
                if (previousMainState.busy === null) {
                    pageMain.removeAttribute('aria-busy');
                } else {
                    pageMain.setAttribute('aria-busy', previousMainState.busy);
                }
                var focused = previousMainState.focused;
                previousMainState = null;
                if (event?.type !== 'pagehide' && document.activeElement === document.body && focused?.isConnected) {
                    focused.focus({ preventScroll: true });
                }
            }
        };
        var startLoading = function (destination) {
            var path = destination.pathname;
            if (skeletonBase && path !== skeletonBase && !path.startsWith(skeletonBase + '/')) {
                return;
            }
            if (pendingDestination === destination.href) return;
            if (!pendingDestination) {
                loader.classList.remove('is-completing');
                loader.classList.add('on');
                progressTimer = window.setTimeout(function () {
                    loader.classList.add('is-visible');
                }, parseFloat(motionStyles.getPropertyValue('--motion-fast')));
            }
            pendingDestination = destination.href;
            window.clearTimeout(skeletonTimer);
            window.clearTimeout(loadingTimeout);

            var segments = path.slice(skeletonBase.length).split('/').filter(Boolean);
            var section = segments[0] || '';
            var kind = Object.hasOwn(skeletonPages, section) ? skeletonPages[section] : 'content';
            if (section === 'account') {
                kind = 'account';
                if (segments[1] === 'settings') kind = 'settings';
                if (segments[1] === 'addresses') kind = segments[2] ? 'address-form' : 'addresses';
                if (segments[1] === 'orders' && segments[2]) kind = 'order';
            }
            if (section === 'order' && segments[2] === 'return') kind = 'return';

            var template = document.querySelector('template[data-page-skeleton="' + kind + '"]');
            var showSkeleton = function () {
                if (!template) return;
                pageSkeleton.replaceChildren(template.content.cloneNode(true));
                pageSkeleton.hidden = false;
                positionSkeleton();
                if (pageMain && !previousMainState) {
                    var focused = document.activeElement;
                    previousMainState = {
                        inert: pageMain.inert,
                        busy: pageMain.getAttribute('aria-busy'),
                        footerInert: pageFooter?.inert,
                        focused: pageMain.contains(focused) || pageFooter?.contains(focused) ? focused : null
                    };
                    pageMain.setAttribute('aria-busy', 'true');
                    pageMain.inert = true;
                    if (pageFooter) pageFooter.inert = true;
                }
                loadingStatus.textContent = loadingStatus.dataset.message;
            };
            if (pageSkeleton.hidden) {
                skeletonTimer = window.setTimeout(showSkeleton, 240);
            } else {
                showSkeleton();
            }
            loadingTimeout = window.setTimeout(stopLoading, 15000);
        };

        window.addEventListener('click', function (event) {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }

            if (event.target.closest('button, input, select, textarea, label, summary')) {
                return;
            }

            var link = event.target.closest('a');
            var href = link ? link.getAttribute('href') || '' : '';

            if (!link || !href || href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href) ||
                (link.target && link.target !== '_self') || link.hasAttribute('download') ||
                (link.origin && link.origin !== window.location.origin) ||
                (link.hash && link.href.split('#')[0] === window.location.href.split('#')[0]) ||
                link.getAttribute('aria-disabled') === 'true') {
                return;
            }

            startLoading(new URL(link.href));
        });

        // Bubble phase: a submit some check above cancelled never starts the bar.
        window.addEventListener('submit', function (event) {
            if (event.defaultPrevented || !(event.target instanceof HTMLFormElement)) return;

            var form = event.target;
            var submitter = event.submitter;
            var target = (submitter && submitter.getAttribute('formtarget')) || form.target;
            var method = ((submitter && submitter.getAttribute('formmethod')) || form.method).toLowerCase();
            var action = new URL((submitter && submitter.getAttribute('formaction')) || form.action, window.location.href);
            if ((target && target !== '_self') || method === 'dialog' || action.origin !== window.location.origin) return;

            startLoading(method === 'get' ? action : new URL(window.location.href));
        });

        finishProgress();
        window.addEventListener('pagehide', function (event) {
            rememberProgress();
            stopLoading(event);
        });
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) stopLoading(event);
        });
        window.addEventListener('resize', positionSkeleton, { passive: true });
        if (skeletonHeader && window.ResizeObserver) {
            new ResizeObserver(positionSkeleton).observe(skeletonHeader);
        }
        ['transitionend', 'transitioncancel'].forEach(function (type) {
            skeletonHeader?.addEventListener(type, function (event) {
                if (event.target === skeletonHeader && event.propertyName === 'transform') positionSkeleton();
            });
        });
    }

    // Messages (the DFCOMMERCE toasts): each steps aside after a moment, pausing while
    // the pointer rests on it, and closes at once with its ×.
    var toastHold = parseFloat(motionStyles.getPropertyValue('--toast-hold'));

    var armToast = function (toast, order) {
        var timer = null;
        var gone = false;
        var remaining = toastHold + order * 140;
        var started = 0;

        toast.style.setProperty('--toast-hold', remaining + 'ms');
        toast.classList.add('is-timed');

        var dismiss = function () {
            if (gone) {
                return;
            }

            gone = true;
            window.clearTimeout(timer);
            toast.classList.add('is-leaving');
            toast.inert = true;

            afterMotion(toast, function () { toast.remove(); });
        };

        var syncTimer = function () {
            if (gone) {
                return;
            }

            var paused = toast.matches(':hover, :focus-within');
            toast.classList.toggle('is-paused', paused);

            if (paused && timer !== null) {
                remaining = Math.max(0, remaining - (performance.now() - started));
                window.clearTimeout(timer);
                timer = null;
            } else if (!paused && timer === null) {
                started = performance.now();
                timer = window.setTimeout(dismiss, remaining);
            }
        };

        toast.addEventListener('mouseenter', syncTimer);
        toast.addEventListener('mouseleave', syncTimer);
        toast.addEventListener('focusin', syncTimer);
        toast.addEventListener('focusout', function () {
            queueMicrotask(syncTimer);
        });

        var close = toast.querySelector('[data-toast-close]');

        if (close) {
            close.addEventListener('click', dismiss);
        }

        syncTimer();
    };

    document.querySelectorAll('#df-toasts .df-toast').forEach(armToast);

    // A toast from script (the cart sidebar, and the like), drawn as the page draws them.
    var TOAST_ICONS = {
        success: '<polyline points="20 6 9 17 4 12"/>',
        warning: '<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
        error: '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
        info: '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>'
    };

    window.sfToast = function (type, message) {
        var stack = document.getElementById('df-toasts');

        if (!stack || !message) {
            return;
        }

        type = TOAST_ICONS[type] ? type : 'info';

        var titles = {};

        try {
            titles = JSON.parse(stack.getAttribute('data-titles') || '{}');
        } catch (e) {
            titles = {};
        }

        var toast = document.createElement('div');
        toast.className = 'flash flash-' + type + ' df-toast df-toast-' + type;
        toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
        toast.innerHTML = '<span class="df-toast-accent" aria-hidden="true"></span>'
            + '<span class="df-toast-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">' + TOAST_ICONS[type] + '</svg></span>'
            + '<span class="df-toast-body"><span class="df-toast-title"></span><span class="df-toast-msg"></span></span>'
            + '<button type="button" class="df-toast-x" data-toast-close aria-label="×"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>'
            + '<span class="df-toast-prog" aria-hidden="true"></span>';
        toast.querySelector('.df-toast-title').textContent = titles[type] || '';
        toast.querySelector('.df-toast-msg').textContent = message;
        stack.appendChild(toast);
        armToast(toast, 0);
    };

    // Phone: the logo row slides away while scrolling down; search and categories stay.
    var header = document.querySelector('.site-header');
    var headerTop = header ? header.querySelector('.hdr-main') : null;

    if (header && headerTop) {
        var lastY = Math.max(0, window.scrollY);
        var travel = 0;
        var ticking = false;
        var topHeight = 0;

        var measure = function () {
            topHeight = headerTop.offsetHeight;
            header.style.setProperty('--hdr-top-h', topHeight + 'px');
            document.documentElement.style.setProperty('--site-header-h', header.offsetHeight + 'px');
        };

        var onScroll = function () {
            var y = Math.max(0, window.scrollY);
            var delta = y - lastY;
            lastY = y;

            ticking = false;

            if (window.innerWidth > 768 || y <= topHeight || reduceMotion.matches) {
                header.classList.remove('hdr-hidden');
                travel = 0;

                return;
            }

            travel = delta < 0 ? Math.min(0, travel) + delta : Math.max(0, travel) + delta;

            if (travel > 16 || travel < -12) {
                header.classList.toggle('hdr-hidden', travel > 0);
                travel = 0;
            }
        };

        measure();
        if (window.ResizeObserver) {
            var headerSize = new ResizeObserver(measure);
            headerSize.observe(header);
            headerSize.observe(headerTop);
        } else {
            window.addEventListener('resize', measure, { passive: true });
            window.addEventListener('load', measure);
        }
        reduceMotion.addEventListener('change', onScroll);
        window.addEventListener('scroll', function () {
            if (!ticking) {
                ticking = true;
                window.requestAnimationFrame(onScroll);
            }
        }, { passive: true });
    }

    // A category rail only loops when one complete set is wider than its container.
    document.querySelectorAll('.category-marquee').forEach(function (rail) {
        if (!window.ResizeObserver) {
            return;
        }

        var group = rail.querySelector('.category-marquee__group');
        var canLoop = window.matchMedia('(hover:hover) and (prefers-reduced-motion:no-preference)');
        var current = group.querySelector('[aria-current="page"]');
        var measureRail = function () {
            var width = group.offsetWidth;
            rail.style.setProperty('--marquee-duration', width / 28 + 's');
            rail.classList.toggle('is-looping', !current && !rail.classList.contains('category-marquee--static')
                && canLoop.matches && width > rail.clientWidth + 1);
        };
        var railSize = new ResizeObserver(measureRail);

        railSize.observe(group);
        railSize.observe(rail);
        canLoop.addEventListener('change', measureRail);
        rail.addEventListener('focusout', function (event) {
            if (!rail.contains(event.relatedTarget) && rail.classList.contains('is-looping')) {
                rail.scrollLeft = 0;
            }
        });
        measureRail();
        if (current) {
            rail.scrollLeft = Math.max(0, current.offsetLeft + current.offsetWidth - rail.clientWidth);
        }
    });

    // Header menus (the phone menu, the account menu): close on a click elsewhere or Escape.
    document.querySelectorAll('details.hdr-menu, details.hdr-acct').forEach(function (menu) {
        document.addEventListener('click', function (event) {
            if (menu.open && !menu.contains(event.target)) {
                menu.open = false;
            }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && menu.open) {
                menu.open = false;
                menu.querySelector('summary').focus();
            }
        });
    });

    // Catalogue filter sheet (a <details>): lock the page behind it, close on the
    // overlay, the × button or Escape.
    document.querySelectorAll('details[data-sheet]').forEach(function (sheet) {
        var root = document.documentElement;
        var panel = sheet.querySelector('.sh-sheet-panel');
        var trigger = sheet.querySelector('summary');
        var closer = panel.querySelector('.sh-sheet-close');

        var shut = function () {
            sheet.open = false;
            panel.inert = true;
            trigger.focus({ preventScroll: true });
        };

        var focusClose = function () {
            if (sheet.open && !panel.contains(document.activeElement)) {
                closer.focus({ preventScroll: true });
            }
        };

        sheet.addEventListener('toggle', function () {
            panel.inert = !sheet.open;
            if (sheet.open) {
                root.classList.add('sh-sheet-open');
                window.requestAnimationFrame(function () {
                    focusClose();
                    if (!panel.contains(document.activeElement)) {
                        afterMotion(panel, focusClose);
                    }
                });
            } else {
                afterMotion(panel, function () {
                    if (!sheet.open) {
                        root.classList.remove('sh-sheet-open');
                    }
                });
            }
        });

        sheet.querySelectorAll('[data-sheet-close]').forEach(function (closer) {
            closer.hidden = false;
            closer.addEventListener('click', function (event) {
                event.preventDefault();
                shut();
            });
        });

        document.addEventListener('keydown', function (event) {
            if (!sheet.open || event.defaultPrevented) {
                return;
            }

            if (event.key === 'Escape') {
                event.preventDefault();
                shut();
            } else {
                keepFocusIn(event, panel);
            }
        });
    });

    // Profile editing: the first view shows the saved details. Closing discards the draft.
    var profileEditor = document.querySelector('[data-profile-editor]');

    if (profileEditor) {
        var profileSummary = profileEditor.querySelector('summary');
        var profileForm = profileEditor.querySelector('form');

        var cancelProfileEdit = function () {
            profileEditor.open = false;
            profileForm.inert = true;
            profileSummary.focus({ preventScroll: true });
            profileForm.reset();
            profileForm.querySelectorAll('[data-saved-value]').forEach(function (field) {
                field.value = field.dataset.savedValue;
                field.setCustomValidity('');
            });
            profileForm.querySelectorAll('.is-invalid').forEach(function (field) {
                field.classList.remove('is-invalid');
            });
            profileForm.querySelectorAll('.co-error').forEach(function (error) { error.remove(); });
        };

        profileSummary.addEventListener('click', function (event) {
            if (profileEditor.open) {
                event.preventDefault();
                cancelProfileEdit();
            }
        });
        profileEditor.addEventListener('toggle', function () {
            profileForm.inert = !profileEditor.open;
        });
        profileEditor.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && profileEditor.open) {
                cancelProfileEdit();
            }
        });
        profileForm.inert = !profileEditor.open;
    }

    // Footer: on a phone each link list folds behind its heading.
    var mobileFooter = window.matchMedia('(max-width: 768px)');

    document.querySelectorAll('[data-ft-acc]').forEach(function (heading) {
        var column = heading.closest('.ft-acc');
        var links = column.querySelector('.ft-acc-body');

        var update = function () {
            var expanded = !mobileFooter.matches || column.classList.contains('open');

            links.inert = !expanded;
            heading.tabIndex = mobileFooter.matches ? 0 : -1;
            heading.setAttribute('aria-expanded', String(expanded));
        };

        heading.addEventListener('click', function () {
            if (mobileFooter.matches) {
                column.classList.toggle('open');
                update();
            }
        });

        mobileFooter.addEventListener('change', update);
        update();
    });
    // Sign-in forms: the eye beside a password shows or hides it.
    document.querySelectorAll('[data-pw-toggle]').forEach(function (button) {
        var input = document.getElementById(button.getAttribute('data-pw-toggle'));

        if (!input) {
            return;
        }

        button.hidden = false;
        button.addEventListener('click', function () {
            var show = input.type === 'password';

            input.type = show ? 'text' : 'password';
            button.classList.toggle('is-on', show);
            button.setAttribute('aria-label', button.getAttribute(show ? 'data-label-hide' : 'data-label-show'));
            input.focus();
        });
    });

    // Sign up: how strong the new password is, as it is typed.
    document.querySelectorAll('[data-pw-meter]').forEach(function (meter) {
        var input = document.getElementById(meter.getAttribute('data-pw-meter'));
        var label = meter.querySelector('.pw-label');
        var words = [];

        try {
            words = JSON.parse(label.getAttribute('data-labels') || '[]');
        } catch (e) {
            words = [];
        }

        if (!input) {
            return;
        }

        var score = function (value) {
            if (!value) {
                return 0;
            }

            if (value.length < 8) {
                return 1;
            }

            var points = 1;

            if (/[a-z]/.test(value) && /[A-Z]/.test(value)) {
                points++;
            }

            if (/\d/.test(value)) {
                points++;
            }

            if (/[^A-Za-z0-9]/.test(value)) {
                points++;
            }

            return Math.min(points, 4);
        };

        var update = function () {
            var points = score(input.value);

            meter.setAttribute('data-score', String(points));

            if (words[points]) {
                label.textContent = words[points];
            }
        };

        meter.hidden = false;
        input.addEventListener('input', update);
        update();
    });
    var optionsDialog = document.getElementById('product-options');
    var optionsForm = optionsDialog?.querySelector('[data-options-form]');
    var optionsError = optionsDialog?.querySelector('[data-options-error]');
    var activeOptions;

    if (optionsForm && typeof optionsDialog.showModal === 'function') {
        var optionsName = optionsDialog.querySelector('[data-options-name]');
        var optionsList = optionsForm.querySelector('[data-options-list]');
        var optionsSubmit = optionsForm.querySelector('[type="submit"]');

        optionsList.addEventListener('change', function () {
            optionsSubmit.disabled = !optionsList.querySelector('input:checked');
            optionsError.hidden = true;
        });

        optionsDialog.querySelector('[data-options-cancel]').addEventListener('click', function () {
            optionsDialog.close();
        });

        document.addEventListener('click', function (event) {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

            var link = event.target.closest('a[data-product-options]');
            if (!link || optionsDialog.open) return;
            if (link.classList.contains('is-added')) {
                event.preventDefault();
                return;
            }

            var choices = link.parentElement.querySelector('template[data-variant-options]');
            if (!choices?.content.querySelector('input:enabled')) return;

            optionsName.textContent = link.dataset.productOptions;
            optionsForm.elements.product.value = link.dataset.product;
            optionsForm.elements.quantity.value = link.dataset.quantity;
            optionsList.replaceChildren(choices.content.cloneNode(true));
            optionsList.scrollTop = 0;
            optionsSubmit.disabled = true;
            optionsError.hidden = true;
            optionsDialog.showModal();
            activeOptions = { opener: link };
            event.preventDefault();
        });

        optionsDialog.addEventListener('close', function () {
            if (optionsDialog.open) return;
            activeOptions?.opener.focus({ preventScroll: true });
            activeOptions = null;
        });
    }

    // Cart sidebar (the DFCOMMERCE drawer). Adding to the cart stays on the page and
    // slides the cart in; the cart buttons open it. Without script every one of these
    // is a plain link or form, and nothing here works out a price.
    // Its own scope: its helper names (load, open, close…) must not replace the page's.
    (function () {
        var drawer = document.getElementById('cs');

        if (drawer && window.fetch && window.FormData) {
            var overlay = document.getElementById('cs-overlay');
            var content = drawer.querySelector('[data-cart-content]');
            var fallback = drawer.querySelector('[data-cart-fallback]');
            var closeButton = drawer.querySelector('.cs-close');
            var cartAddStatus = document.getElementById('cart-add-status');
            var root = document.documentElement;
            var changed = false;
            var lastFocus = null;
            var closing = null;
            var updates = Promise.resolve();
            var currentHtml = null;

            drawer.inert = true;
            drawer.hidden = false;
            overlay.hidden = false;

            var bn = root.lang === 'bn';
            var digits = function (n) {
                var text = String(n);

                return bn ? text.replace(/[0-9]/g, function (d) { return '০১২৩৪৫৬৭৮৯'.charAt(+d); }) : text;
            };

            var say = function (type, message) {
                window.sfToast(type, message);
            };

            var enqueue = function (operation) {
                var result = updates.then(operation);
                updates = result.catch(function () {});
                return result;
            };

            var showFailure = function () {
                if (currentHtml === null) {
                    fallback.hidden = false;
                } else {
                    say('error', drawer.dataset.cartError);
                }
            };

            var setCount = function (count) {
                var label = digits(count);
                drawer.querySelectorAll('[data-cart-count]').forEach(function (el) {
                    el.textContent = label;
                });

                document.querySelectorAll('.hdr-cart, .tab-cart').forEach(function (link) {
                    var inTab = link.classList.contains('tab-cart');
                    var holder = inTab ? link.querySelector('.tab-cart-ico') : link;
                    var badge = holder && holder.querySelector(inTab ? '.tab-badge' : '.hdr-badge');

                    if (!holder) {
                        return;
                    }

                    if (count > 0) {
                        if (!badge) {
                            badge = document.createElement('span');
                            badge.className = inTab ? 'tab-badge' : 'hdr-badge';
                            holder.appendChild(badge);
                        }

                        if (badge.textContent !== label) {
                            badge.textContent = label;
                            playFeedback(badge, [
                                { transform: 'scale(1.14)' },
                                { transform: 'scale(1)' },
                            ]);
                        }
                        badge.setAttribute('aria-label', drawer.dataset.countLabel.replace(':n', label));
                    } else if (badge) {
                        badge.remove();
                    }
                });
            };

            var paint = function (body) {
                // Cart events for the shop's marketing tags (add/remove), if any run.
                (body.track || []).forEach(function (ev) {
                    document.dispatchEvent(new CustomEvent('sf:track', { detail: ev }));
                });

                if (typeof body.html === 'string' && body.html !== currentHtml) {
                    var previous = content.querySelector('.cs-body');
                    var action = document.activeElement;
                    var row = content.contains(action) ? action.closest('.cs-line') : null;
                    var step = row ? action.getAttribute('data-cart-step') : null;
                    var scroll = previous ? previous.scrollTop : 0;
                    var wasFocused = content.contains(action);

                    content.innerHTML = body.html;
                    content.querySelector('.cs-body').scrollTop = scroll;
                    currentHtml = body.html;
                    fallback.hidden = true;

                    if (wasFocused && !drawer.inert) {
                        var replacement = row && Array.from(content.querySelectorAll('.cs-line')).find(function (line) {
                            return line.dataset.sku === row.dataset.sku;
                        });
                        var next = replacement && Array.from(replacement.querySelectorAll('[data-cart-step]')).find(function (button) {
                            return !button.disabled && button.dataset.cartStep === step;
                        });
                        (next || (replacement && replacement.querySelector('[data-cart-step]:enabled')) || closeButton)
                            .focus({ preventScroll: true });
                    }
                }

                if (body && typeof body.count === 'number') {
                    setCount(body.count);
                }

                ((body && body.messages) || []).forEach(function (m) {
                    if (m.type !== 'success') {
                        say(m.type, m.message);
                    }
                });
            };

            var ask = function (url, data) {
                var options = { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } };

                if (data) {
                    options.method = 'POST';
                    options.body = data;
                }

                return fetch(url, options).then(function (response) {
                    return response.json().then(function (body) {
                        body.httpOk = response.ok;

                        return body;
                    });
                });
            };

            var refresh = function () {
                return ask(drawer.getAttribute('data-drawer-url')).then(function (body) {
                    if (!body.httpOk || typeof body.html !== 'string') {
                        throw new Error('Cart refresh failed');
                    }
                    paint(body);
                });
            };

            var open = function (shouldRefresh, opener) {
                if (drawer.classList.contains('on')) {
                    return;
                }

                lastFocus = opener || document.activeElement;
                closing = null;
                drawer.inert = false;
                root.classList.add('cs-open');
                drawer.classList.add('on');
                overlay.classList.add('on');
                closeButton.focus({ preventScroll: true });

                if (shouldRefresh) {
                    fallback.hidden = true;
                    drawer.classList.add('is-loading');
                    enqueue(refresh).catch(showFailure).finally(function () {
                        drawer.classList.remove('is-loading');
                    });
                }
            };

            var close = function () {
                var currentClose = {};
                closing = currentClose;
                drawer.classList.remove('on');
                overlay.classList.remove('on');
                drawer.inert = true;

                if (lastFocus && lastFocus.isConnected) {
                    lastFocus.focus({ preventScroll: true });
                }

                afterMotion(drawer, function () {
                    if (closing === currentClose) {
                        root.classList.remove('cs-open');

                        // The cart and checkout pages show the basket too: bring them up to date.
                        if (document.querySelector('[data-cart], [data-checkout]')) {
                            updates.then(function () {
                                if (changed && closing === currentClose) {
                                    window.location.reload();
                                }
                            });
                        }
                    }
                });
            };

            var form = function (fields) {
                var data = new FormData();
                data.append('_token', csrf(drawer));
                Object.keys(fields).forEach(function (key) { data.append(key, fields[key]); });

                return data;
            };

            document.addEventListener('click', function (event) {
                var opener = event.target.closest('[data-cart-open]');

                if (opener && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
                    event.preventDefault();
                    open(true, opener);

                    return;
                }

                if (event.target.closest('[data-cart-close]') && (drawer.contains(event.target) || event.target === overlay)) {
                    if (event.target.closest('a[href]')) {
                        close();

                        return;
                    }

                    event.preventDefault();
                    close();

                    return;
                }

                var step = event.target.closest('[data-cart-qty]');
                var trash = event.target.closest('[data-cart-remove]');
                var line = (step || trash) && (step || trash).closest('.cs-line');

                if (!line || !drawer.contains(line) || line.classList.contains('is-busy')) {
                    return;
                }

                event.preventDefault();
                line.classList.add('is-busy');
                enqueue(async function () {
                    var fields = { sku: line.dataset.sku };
                    if (step) {
                        var row = Array.from(content.querySelectorAll('.cs-line')).find(function (item) { return item.dataset.sku === fields.sku; });
                        var stepNow = row && row.querySelector('[data-cart-step="' + step.dataset.cartStep + '"]:enabled');
                        if (!stepNow) {
                            return;
                        }
                        fields.quantity = stepNow.dataset.cartQty;
                        fields.drawer = '1';
                    }

                    var body = await ask(drawer.dataset[trash ? 'removeUrl' : 'qtyUrl'], form(fields));
                    changed = changed || body.httpOk;
                    if (typeof body.html === 'string') {
                        paint(body);
                    } else if (!body.httpOk) {
                        say('error', body.message || drawer.dataset.cartError);
                    } else {
                        await refresh();
                    }
                }).catch(showFailure).finally(function () {
                    line.classList.remove('is-busy');
                });
            });

            document.addEventListener('keydown', function (event) {
                if (!drawer.classList.contains('on') || event.defaultPrevented) {
                    return;
                }

                if (event.key === 'Escape') {
                    event.preventDefault();
                    close();
                } else {
                    keepFocusIn(event, drawer);
                }
            });

            // Add to cart (product cards and the product page): stay here and slide the cart in.
            // Captured first, so the form's own once-only lock never sees a submit that went by script.
            var addUrl = drawer.getAttribute('data-add-url');
            var addedTimers = new WeakMap();

            document.addEventListener('submit', function (event) {
                var adding = event.target;

                if (!(adding instanceof HTMLFormElement) || new URL(adding.action, window.location.href).pathname !== new URL(addUrl, window.location.href).pathname) {
                    return;
                }

                // "Buy now" goes on to checkout as a normal post.
                if (event.submitter && event.submitter.name === 'buy_now') {
                    return;
                }

                event.preventDefault();

                var button = event.submitter || adding.querySelector('[type="submit"]') || document.querySelector('[type="submit"][form="' + adding.id + '"]');

                if (button) {
                    if (button.getAttribute('aria-busy') === 'true' || button.classList.contains('is-added')) {
                        return;
                    }

                    button.setAttribute('aria-busy', 'true');
                }

                var selection = adding === optionsForm ? activeOptions : null;
                var trigger = selection?.opener || button;
                var showAddError = function (message) {
                    if (selection && selection === activeOptions && optionsDialog.open) {
                        optionsError.textContent = message;
                        optionsError.hidden = false;
                    } else {
                        say('error', message);
                    }
                };
                if (selection) optionsError.hidden = true;

                var data = new FormData(adding);
                enqueue(function () {
                    return ask(addUrl, data).then(function (body) {
                        var added = body.httpOk && body.ok;
                        if (!selection || added) paint(body);

                        if (!added) {
                            if (selection || !Array.isArray(body.messages)) {
                                var failure = (body.messages || []).find(function (message) { return message.type === 'error'; });
                                showAddError(failure?.message || drawer.dataset.cartError);
                            }
                            return;
                        }

                        changed = true;
                        if (selection && selection === activeOptions && optionsDialog.open) {
                            activeOptions = null;
                            optionsDialog.close();
                        }
                        var success = (body.messages || []).find(function (message) { return message.type === 'success'; });
                        if (success) cartAddStatus?.replaceChildren(success.message);

                        var openAddedCart = function () {
                            if (!optionsDialog?.open && !loader?.classList.contains('on')) open(false, trigger);
                        };
                        if (trigger?.classList.contains('v2-add')) {
                            window.clearTimeout(addedTimers.get(trigger));
                            trigger.classList.add('is-added');
                            addedTimers.set(trigger, window.setTimeout(function () {
                                trigger.classList.remove('is-added');
                            }, 1300));

                            if (!reduceMotion.matches) {
                                window.setTimeout(openAddedCart, parseFloat(motionStyles.getPropertyValue('--motion-panel')));
                                return;
                            }
                        }
                        openAddedCart();
                    });
                }).catch(function () {
                    showAddError(drawer.dataset.cartError);
                })
                    .then(function () {
                        if (button) {
                            button.removeAttribute('aria-busy');
                        }
                    });
            }, true);
        }
    })();
    // Search suggestions (the DFCOMMERCE dropdown): recent searches and category chips
    // while empty; products, categories and brands as you type. Without script the
    // search box simply searches.
    (function () {
        var header = document.querySelector('.site-header[data-suggest-url]');
        var inputs = header ? [].slice.call(header.querySelectorAll('form[role="search"] input[name="q"]')) : [];

        var searchLoading = document.getElementById('search-loading-template');
        if (!inputs.length || !window.fetch || !searchLoading) {
            return;
        }

        var parse = function (text, fallback) {
            try {
                return JSON.parse(text || '');
            } catch (e) {
                return fallback;
            }
        };
        var url = header.getAttribute('data-suggest-url');
        var trending = parse(header.getAttribute('data-trending'), []);
        var words = parse(header.getAttribute('data-search-labels'), {});
        var panel = document.createElement('div');
        var input = null;
        var form = null;
        var items = [];
        var active = -1;
        var cache = new Map();
        var timer = null;
        var shown = false;
        var suggestionRequest = null;
        var placementFrame = null;
        var headerMoving = false;
        var KEY = 'sf_recent_searches';

        panel.className = 'srch-panel';
        panel.id = 'search-suggestions';
        panel.inert = true;
        panel.setAttribute('role', 'listbox');
        document.body.appendChild(panel);

        var recent = function () {
            try {
                return parse(window.localStorage.getItem(KEY), []) || [];
            } catch (e) {
                return [];
            }
        };
        var remember = function (term) {
            term = (term || '').trim();

            if (!term) {
                return;
            }

            try {
                var list = recent().filter(function (x) { return x.toLowerCase() !== term.toLowerCase(); });
                list.unshift(term);
                window.localStorage.setItem(KEY, JSON.stringify(list.slice(0, 6)));
            } catch (e) { /* private mode: no history */ }
        };
        var forget = function (term) {
            try {
                window.localStorage.setItem(KEY, JSON.stringify(recent().filter(function (x) { return x !== term; })));
            } catch (e) { /* nothing kept */ }
        };
        var esc = function (text) {
            return String(text || '').replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        };
        var mark = function (name, q) {
            var at = (name || '').toLowerCase().indexOf((q || '').toLowerCase());

            if (!q || at < 0) {
                return esc(name);
            }

            return esc(name.slice(0, at)) + '<mark>' + esc(name.slice(at, at + q.length)) + '</mark>' + esc(name.slice(at + q.length));
        };
        var say = function (key, q) {
            return esc(words[key] || '').replace(':q', esc(q || ''));
        };
        var ICON_CAT = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>';
        var ICON_BRAND = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.59 13.41 13.42 20.6a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>';
        var ICON_RECENT = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M3 3v5h5"/><path d="M3.05 13A9 9 0 1 0 6 5.3L3 8"/><path d="M12 7v5l3 2"/></svg>';

        var place = function () {
            if (!form) {
                return;
            }

            var bar = form.querySelector('.search-bar') || form;
            var box = bar.getBoundingClientRect();
            if (!box.width) {
                hide();
                return;
            }

            var viewport = window.visualViewport;
            var top = box.bottom + 6;
            var bottom = viewport ? viewport.offsetTop + viewport.height : window.innerHeight;
            var left = viewport ? Math.max(box.left, viewport.offsetLeft) : box.left;
            var right = viewport ? Math.min(box.right, viewport.offsetLeft + viewport.width) : box.right;
            if (right <= left || top >= bottom) {
                hide();
                return;
            }
            panel.style.left = left + 'px';
            panel.style.top = top + 'px';
            panel.style.width = right - left + 'px';
            panel.style.setProperty('--search-available', Math.max(0, bottom - top - 8) + 'px');
        };
        var show = function () {
            shown = true;
            panel.inert = false;
            panel.classList.add('is-open');
            input.setAttribute('aria-expanded', 'true');
            place();
        };
        var hide = function () {
            shown = false;
            window.clearTimeout(timer);
            suggestionRequest?.abort();
            suggestionRequest = null;
            panel.inert = true;
            panel.classList.remove('is-open');
            input?.setAttribute('aria-expanded', 'false');
            input?.removeAttribute('aria-activedescendant');
            active = -1;
        };
        var collect = function () {
            items = [].slice.call(panel.querySelectorAll('.srch-item'));
            items.forEach(function (item, index) {
                item.id = 'search-suggestion-' + index;
                item.tabIndex = -1;
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', 'false');
                if (item.querySelector('[data-clear]')) {
                    item.setAttribute('aria-keyshortcuts', 'Delete');
                }
            });

            panel.scrollTop = 0;
            input.removeAttribute('aria-activedescendant');
            active = -1;
        };
        var select = function (at) {
            if (items[active]) {
                items[active].classList.remove('is-active');
                items[active].setAttribute('aria-selected', 'false');
            }

            active = at;
            items[active].classList.add('is-active');
            items[active].setAttribute('aria-selected', 'true');
            input.setAttribute('aria-activedescendant', items[active].id);
        };
        var highlight = function (at) {
            if (!items.length) {
                return;
            }

            select((at + items.length) % items.length);
            var item = items[active];
            var panelBox = panel.getBoundingClientRect();
            var itemBox = item.getBoundingClientRect();
            var inset = panel.clientTop;

            if (itemBox.top < panelBox.top + inset) {
                panel.scrollTop += itemBox.top - panelBox.top - inset;
            } else if (itemBox.bottom > panelBox.top + inset + panel.clientHeight) {
                panel.scrollTop += itemBox.bottom - panelBox.top - inset - panel.clientHeight;
            }
        };

        var empty = function () {
            var html = '';
            var list = recent();

            if (list.length) {
                html += '<div class="srch-sect"><p class="srch-label">' + say('recent') + '</p>';
                list.forEach(function (term) {
                    html += '<button type="button" class="srch-item srch-recent" data-term="' + esc(term) + '">' + ICON_RECENT + '<span>' + esc(term) + '</span><i class="srch-x" data-clear="' + esc(term) + '" aria-hidden="true">✕</i></button>';
                });
                html += '</div>';
            }

            if (trending.length) {
                html += '<div class="srch-sect"><p class="srch-label">' + say('trending') + '</p><div class="srch-chips">';
                trending.forEach(function (term) {
                    html += '<button type="button" class="srch-item srch-chip" data-term="' + esc(term) + '">' + esc(term) + '</button>';
                });
                html += '</div></div>';
            }

            panel.innerHTML = html || '<div class="srch-none">' + say('start') + '</div>';
            collect();
        };

        var results = function (d) {
            var q = d.q;
            var html = '';
            var total = d.products.length + d.categories.length + d.brands.length;

            if (!total) {
                panel.innerHTML = '<div class="srch-none">' + say('none', q) + '</div><a class="srch-item srch-all" href="' + esc(d.all) + '">' + say('everything') + '</a>';
                collect();

                return;
            }

            if (d.products.length) {
                html += '<div class="srch-sect"><p class="srch-label">' + say('products') + '</p>';
                d.products.forEach(function (p) {
                    html += '<a class="srch-item srch-prod" href="' + esc(p.url) + '">'
                        + '<span class="srch-thumb">' + (p.image ? '<img src="' + esc(p.image) + '" alt="" loading="lazy">' : '') + '</span>'
                        + '<span class="srch-pmeta"><span class="srch-pname">' + mark(p.name, q) + '</span>'
                        + (p.brand ? '<span class="srch-pbrand">' + esc(p.brand) + '</span>' : '') + '</span>'
                        + '<span class="srch-pprice">' + esc(p.price) + (p.compare ? '<s>' + esc(p.compare) + '</s>' : '') + '</span></a>';
                });
                html += '</div>';
            }

            if (d.categories.length) {
                html += '<div class="srch-sect"><p class="srch-label">' + say('categories') + '</p>';
                d.categories.forEach(function (c) {
                    html += '<a class="srch-item srch-row" href="' + esc(c.url) + '">' + ICON_CAT + '<span>' + mark(c.name, q) + '</span></a>';
                });
                html += '</div>';
            }

            if (d.brands.length) {
                html += '<div class="srch-sect"><p class="srch-label">' + say('brands') + '</p>';
                d.brands.forEach(function (b) {
                    html += '<a class="srch-item srch-row" href="' + esc(b.url) + '">' + ICON_BRAND + '<span>' + mark(b.name, q) + '</span></a>';
                });
                html += '</div>';
            }

            panel.innerHTML = html + '<a class="srch-item srch-all" href="' + esc(d.all) + '">' + say('all', q) + '</a>';
            collect();
        };

        var ask = function (q) {
            var request = new AbortController();
            suggestionRequest = request;
            fetch(url + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: request.signal })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Search suggestions unavailable');
                    }
                    return response.json();
                })
                .then(function (d) {
                    d.products = d.products || [];
                    d.categories = d.categories || [];
                    d.brands = d.brands || [];
                    cache.set(q, d);
                    if (cache.size > 20) {
                        cache.delete(cache.keys().next().value);
                    }

                    if (shown && suggestionRequest === request && input.value.trim() === q) {
                        results(d);
                        show();
                    }
                })
                .catch(function () {
                    if (!request.signal.aborted && shown && suggestionRequest === request) {
                        var resultsUrl = new URL(form.action);
                        resultsUrl.searchParams.set('q', q);
                        panel.innerHTML = '<div class="srch-none" role="status">' + say('error') + '</div><a class="srch-item srch-all" href="' + esc(resultsUrl.href) + '">' + say('all', q) + '</a>';
                        collect();
                    }
                });
        };

        var typed = function () {
            var q = input.value.trim();

            window.clearTimeout(timer);
            suggestionRequest?.abort();
            suggestionRequest = null;

            if (q.length < 2) {
                empty();
                show();

                return;
            }

            if (cache.has(q)) {
                results(cache.get(q));
                show();

                return;
            }

            if (!panel.querySelector('.srch-loading')) {
                panel.replaceChildren(searchLoading.content.cloneNode(true));
                collect();
            }
            show();
            timer = window.setTimeout(function () { ask(q); }, 170);
        };

        var choose = function (el) {
            if (el.hasAttribute('data-term')) {
                if (input && form) {
                    input.value = el.getAttribute('data-term');
                    remember(input.value);
                    form.requestSubmit();
                }

                return;
            }

            if (el.tagName === 'A') {
                el.click();
            }
        };

        inputs.forEach(function (field) {
            var owner = field.closest('form');

            field.setAttribute('role', 'combobox');
            field.setAttribute('aria-autocomplete', 'list');
            field.setAttribute('aria-controls', panel.id);
            field.setAttribute('aria-expanded', 'false');
            var start = function () {
                if (shown && input === field) {
                    return;
                }
                hide();
                input = field;
                form = owner;
                typed();
            };

            field.addEventListener('focus', start);
            field.addEventListener('click', start);
            field.addEventListener('input', function () {
                input = field;
                form = owner;
                typed();
            });
            field.addEventListener('keydown', function (event) {
                if (!shown && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
                    start();
                }
                if (!shown || event.isComposing) {
                    return;
                }

                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    highlight(active + 1);
                } else if (event.key === 'ArrowUp') {
                    event.preventDefault();
                    highlight(active < 0 ? items.length - 1 : active - 1);
                } else if (event.key === 'Enter' && active >= 0 && items[active]) {
                    event.preventDefault();
                    choose(items[active]);
                } else if (event.key === 'Escape') {
                    event.preventDefault();
                    hide();
                } else if (event.key === 'Delete' && items[active]?.querySelector('[data-clear]')) {
                    event.preventDefault();
                    forget(items[active].dataset.term);
                    empty();
                }
            });

            if (owner) {
                owner.addEventListener('submit', function (event) {
                    remember(field.value);
                    if (!event.defaultPrevented) hide();
                });
            }
        });

        panel.addEventListener('mousedown', function (event) {
            if (event.button === 0 && event.target.closest('.srch-item')) {
                event.preventDefault();
            }
        });
        panel.addEventListener('click', function (event) {
            var clear = event.target.closest('[data-clear]');

            if (clear) {
                event.preventDefault();
                event.stopPropagation();
                forget(clear.getAttribute('data-clear'));
                empty();
                place();

                return;
            }

            var item = event.target.closest('.srch-item');

            if (item?.tagName === 'A') {
                remember(input.value);
                if (!event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) hide();
            } else if (item) {
                event.preventDefault();
                choose(item);
            }
        });

        panel.addEventListener('mousemove', function (event) {
            var item = event.target.closest('.srch-item');
            var at = item ? items.indexOf(item) : -1;

            if (at >= 0 && at !== active) {
                select(at);
            }
        });

        document.addEventListener('click', function (event) {
            if (shown && !panel.contains(event.target) && !(form && form.contains(event.target))) {
                hide();
            }
        });
        document.addEventListener('focusin', function (event) {
            if (shown && event.target !== input && !panel.contains(event.target)) {
                hide();
            }
        });
        var schedulePlacement = function () {
            if (!shown || placementFrame !== null) {
                return;
            }

            placementFrame = window.requestAnimationFrame(function () {
                placementFrame = null;
                if (shown) {
                    place();
                    if (headerMoving) {
                        schedulePlacement();
                    }
                }
            });
        };

        window.addEventListener('scroll', schedulePlacement, { passive: true });
        window.addEventListener('resize', schedulePlacement, { passive: true });
        window.visualViewport?.addEventListener('resize', schedulePlacement, { passive: true });
        window.visualViewport?.addEventListener('scroll', schedulePlacement, { passive: true });
        if (header) {
            var trackHeader = function (event) {
                if (event.target === header && event.propertyName === 'transform') {
                    headerMoving = event.type === 'transitionrun';
                    schedulePlacement();
                }
            };

            ['transitionrun', 'transitionend', 'transitioncancel'].forEach(function (type) {
                header.addEventListener(type, trackHeader);
            });
        }
    })();
    // Share a product (DFCOMMERCE): the device's share sheet where there is one,
    // otherwise the link is copied and the button says so.
    document.querySelectorAll('[data-share]').forEach(function (button) {
        var copiedTimer;
        var failure = function () { window.sfToast('error', button.dataset.shareError); };

        button.addEventListener('click', function () {
            var data = { title: button.getAttribute('data-share-title') || document.title, url: button.getAttribute('data-share-url') || window.location.href };

            if (navigator.share) {
                navigator.share(data).catch(function (error) {
                    if (error.name !== 'AbortError') {
                        failure();
                    }
                });

                return;
            }

            if (!navigator.clipboard) {
                failure();
                return;
            }

            navigator.clipboard.writeText(data.url).then(function () {
                button.classList.add('copied');
                window.clearTimeout(copiedTimer);
                copiedTimer = window.setTimeout(function () { button.classList.remove('copied'); }, 1600);
            }).catch(failure);
        });
    });
    // Product tabs (DFCOMMERCE): Description | Customer reviews. A link to #reviews
    // (the rating line, an order's "Write a review", coming back after posting) opens
    // the reviews. Without script both show, one under the other.
    document.querySelectorAll('[data-tabs]').forEach(function (box) {
        var tabs = [].slice.call(box.querySelectorAll('[data-tab]'));
        var panels = [].slice.call(box.querySelectorAll('[data-panel]'));

        var show = function (name, scroll) {
            if (!tabs.some(function (tab) { return tab.getAttribute('data-tab') === name; })) {
                return;
            }

            tabs.forEach(function (tab) {
                var on = tab.getAttribute('data-tab') === name;

                tab.classList.toggle('is-on', on);
                tab.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            panels.forEach(function (panel) {
                panel.hidden = panel.getAttribute('data-panel') !== name;
            });

            if (scroll) {
                box.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        };

        tabs.forEach(function (tab) {
            tab.addEventListener('click', function (event) {
                event.preventDefault();
                show(tab.getAttribute('data-tab'), false);
            });
        });

        // Any other link to #reviews on the page opens that tab.
        document.querySelectorAll('a[href="#reviews"]').forEach(function (link) {
            if (box.contains(link)) {
                return;
            }

            link.addEventListener('click', function (event) {
                event.preventDefault();
                show('reviews', true);
            });
        });

        var start = box.querySelector('[data-panel][data-open]');
        var wanted = start ? start.getAttribute('data-panel') : window.location.hash.replace('#', '');

        if (wanted && panels.some(function (panel) { return panel.getAttribute('data-panel') === wanted; })) {
            show(wanted, true);
        } else {
            show(tabs[0].getAttribute('data-tab'), false);
        }
    });
    // Order progress on a phone: the line of steps opens on the current one.
    document.querySelectorAll('[data-op-steps]').forEach(function (line) {
        var now = line.querySelector('[aria-current="step"]');

        if (now && line.scrollWidth > line.clientWidth) {
            line.scrollLeft = now.offsetLeft - (line.clientWidth - now.offsetWidth) / 2;
        }
    });
    // Review photos: up to five pictures of at most 5 MB each, shown as you add them,
    // and made smaller (1600px, JPEG) before they are sent.
    document.querySelectorAll('[data-review-photos]').forEach(function (picker) {
        var input = picker.querySelector('input[type="file"]');
        var thumbs = picker.querySelector('[data-review-thumbs]');
        var addButton = picker.querySelector('.pd-rev-add');
        var error = picker.parentNode.querySelector('[data-review-photo-error]');
        var max = Number(picker.getAttribute('data-max')) || 5;
        var maxBytes = Number(picker.getAttribute('data-max-bytes')) || 5242880;
        var chosen = [];

        if (!input || !window.DataTransfer || !window.FileReader) {
            return;
        }

        var say = function (text) {
            if (error) {
                error.textContent = text || '';
                error.hidden = !text;
            }
        };

        var sync = function () {
            var list = new DataTransfer();

            chosen.forEach(function (item) { list.items.add(item.file); });
            input.files = list.files;
            addButton.hidden = chosen.length >= max;
            thumbs.innerHTML = '';
            chosen.forEach(function (item, at) {
                var cell = document.createElement('span');
                cell.className = 'pd-rev-thumb';
                var image = document.createElement('img');
                image.src = item.preview;
                image.alt = '';
                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'pd-rev-thumb-x';
                remove.setAttribute('aria-label', picker.getAttribute('data-msg-remove') || '×');
                remove.textContent = '×';
                remove.addEventListener('click', function () {
                    chosen.splice(at, 1);
                    say('');
                    sync();
                });
                cell.appendChild(image);
                cell.appendChild(remove);
                thumbs.appendChild(cell);
            });
        };

        // A picture made at most 1600px on its longest side, as a JPEG file.
        var shrink = function (file) {
            return new Promise(function (resolve) {
                var reader = new FileReader();

                reader.onload = function () {
                    var image = new Image();

                    image.onload = function () {
                        var scale = Math.min(1, 1600 / Math.max(image.width, image.height));
                        var canvas = document.createElement('canvas');
                        canvas.width = Math.round(image.width * scale);
                        canvas.height = Math.round(image.height * scale);
                        var ctx = canvas.getContext('2d');
                        ctx.fillStyle = '#fff';
                        ctx.fillRect(0, 0, canvas.width, canvas.height);
                        ctx.drawImage(image, 0, 0, canvas.width, canvas.height);
                        canvas.toBlob(function (blob) {
                            var small = blob && blob.size < file.size ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file;
                            var thumb = document.createElement('canvas');
                            var t = 160 / Math.max(canvas.width, canvas.height);
                            thumb.width = Math.round(canvas.width * t);
                            thumb.height = Math.round(canvas.height * t);
                            thumb.getContext('2d').drawImage(canvas, 0, 0, thumb.width, thumb.height);
                            resolve({ file: small, preview: thumb.toDataURL('image/jpeg', 0.8) });
                        }, 'image/jpeg', 0.85);
                    };
                    image.onerror = function () { resolve(null); };
                    image.src = reader.result;
                };
                reader.onerror = function () { resolve(null); };
                reader.readAsDataURL(file);
            });
        };

        input.addEventListener('change', function () {
            var picked = [].slice.call(input.files || []);
            var problem = '';

            picked = picked.filter(function (file) {
                if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
                    problem = picker.getAttribute('data-msg-type');

                    return false;
                }

                if (file.size > maxBytes) {
                    problem = picker.getAttribute('data-msg-big');

                    return false;
                }

                return true;
            });

            if (chosen.length + picked.length > max) {
                problem = picker.getAttribute('data-msg-many');
                picked = picked.slice(0, Math.max(0, max - chosen.length));
            }

            say(problem);

            Promise.all(picked.map(shrink)).then(function (ready) {
                ready.forEach(function (item) {
                    if (item) {
                        chosen.push(item);
                    }
                });
                sync();
            });
        });
    });

    // Review photos, full size: a tap opens the photo over the page; arrows move
    // between the review's photos; Esc, the × or the backdrop closes it.
    (function () {
        var links = document.querySelectorAll('[data-lightbox]');

        if (!links.length) {
            return;
        }

        var box = document.createElement('div');
        box.className = 'lb';
        box.hidden = true;
        box.innerHTML = '<button type="button" class="lb-x" aria-label="×">×</button><button type="button" class="lb-prev" aria-label="‹">‹</button><img class="lb-img" alt=""><button type="button" class="lb-next" aria-label="›">›</button>';
        document.body.appendChild(box);

        var image = box.querySelector('.lb-img');
        var group = [];
        var at = 0;

        var showAt = function (n) {
            at = (n + group.length) % group.length;
            image.src = group[at].getAttribute('href');
            image.alt = (group[at].querySelector('img') || {}).alt || '';
            box.querySelector('.lb-prev').hidden = group.length < 2;
            box.querySelector('.lb-next').hidden = group.length < 2;
        };

        var close = function () {
            box.hidden = true;
            document.documentElement.classList.remove('lb-open');
        };

        links.forEach(function (link) {
            link.addEventListener('click', function (event) {
                event.preventDefault();
                group = [].slice.call(link.parentNode.querySelectorAll('[data-lightbox]'));
                showAt(group.indexOf(link));
                box.hidden = false;
                document.documentElement.classList.add('lb-open');
            });
        });

        box.addEventListener('click', function (event) {
            if (event.target === box || event.target.classList.contains('lb-x')) {
                close();
            } else if (event.target.classList.contains('lb-prev')) {
                showAt(at - 1);
            } else if (event.target.classList.contains('lb-next')) {
                showAt(at + 1);
            }
        });

        document.addEventListener('keydown', function (event) {
            if (box.hidden) {
                return;
            }

            if (event.key === 'Escape') {
                close();
            } else if (event.key === 'ArrowLeft') {
                showAt(at - 1);
            } else if (event.key === 'ArrowRight') {
                showAt(at + 1);
            }
        });
    })();
})();

/*
 * The home page slider (the shop's slides, kept in Banij): one picture at a
 * time with a crossfade, dots to choose one, a swipe on a phone, the arrow
 * keys when it has focus. It moves on by itself every five seconds, except
 * while a pointer is over it, something in it has focus, the tab is hidden
 * or the visitor asked for less motion. A picture that will not load is
 * dropped from the turn; when none do, the shop's text banner shows instead.
 */
(function () {
    'use strict';

    var INTERVAL = 5000;
    var SWIPE = 40;

    document.querySelectorAll('[data-hero-slider]').forEach(function (root) {
        var slides = Array.prototype.slice.call(root.querySelectorAll('.hero-slide'));
        var dots = Array.prototype.slice.call(root.querySelectorAll('.hero-dot'));
        var broken = slides.map(function () { return false; });
        var current = 0;
        var timer = null;
        var hovered = false;
        var focused = false;
        var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        var show = function (index) {
            current = index;
            slides.forEach(function (slide, i) {
                var on = i === index;
                slide.classList.toggle('is-active', on);
                if (on) {
                    slide.removeAttribute('aria-hidden');
                } else {
                    slide.setAttribute('aria-hidden', 'true');
                }
            });
            dots.forEach(function (dot, i) {
                if (i === index) {
                    dot.setAttribute('aria-current', 'true');
                } else {
                    dot.removeAttribute('aria-current');
                }
            });
        };

        // The next picture that loads, `step` places on, round the end.
        var step = function (by) {
            for (var n = 1; n <= slides.length; n++) {
                var i = ((current + by * n) % slides.length + slides.length) % slides.length;
                if (!broken[i]) {
                    show(i);
                    return;
                }
            }
        };

        var usable = function () {
            return broken.filter(function (b) { return !b; }).length;
        };

        var stop = function () {
            if (timer !== null) {
                window.clearInterval(timer);
                timer = null;
            }
        };

        var start = function () {
            stop();
            if (reduced || hovered || focused || document.hidden || usable() < 2) {
                return;
            }
            timer = window.setInterval(function () { step(1); }, INTERVAL);
        };

        var drop = function (i) {
            if (broken[i]) {
                return;
            }
            broken[i] = true;
            if (dots[i]) {
                dots[i].hidden = true;
            }

            if (usable() === 0) {
                stop();
                root.hidden = true;
                var fallback = document.getElementById(root.getAttribute('data-fallback-id') || '');
                if (fallback) {
                    fallback.hidden = false;
                }
                return;
            }

            if (usable() < 2) {
                var dotsBox = root.querySelector('.hero-dots');
                if (dotsBox) {
                    dotsBox.hidden = true;
                }
            }
            if (i === current) {
                step(1);
            }
            start();
        };

        slides.forEach(function (slide, i) {
            var image = slide.querySelector('img');
            if (!image) {
                return;
            }
            image.addEventListener('error', function () { drop(i); });
            // It may have failed before this script ran (a picture still waiting
            // to load is not complete, so only a broken one is dropped here).
            if (image.complete && image.naturalWidth === 0) {
                drop(i);
            }
        });

        // The other pictures wait for the page to finish loading, then load in
        // the background: a hidden slide would not ask for its own, and would
        // fade in empty the first time it came round.
        var warm = function () {
            slides.forEach(function (slide) {
                var image = slide.querySelector('img');
                if (image && image.getAttribute('loading') === 'lazy') {
                    image.setAttribute('loading', 'eager');
                }
            });
        };
        if (document.readyState === 'complete') {
            warm();
        } else {
            window.addEventListener('load', warm);
        }

        dots.forEach(function (dot, i) {
            dot.addEventListener('click', function () {
                show(i);
                start();
            });
        });

        root.addEventListener('mouseenter', function () { hovered = true; stop(); });
        root.addEventListener('mouseleave', function () { hovered = false; start(); });
        root.addEventListener('focusin', function () { focused = true; stop(); });
        root.addEventListener('focusout', function (event) {
            if (!root.contains(event.relatedTarget)) {
                focused = false;
                start();
            }
        });
        root.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                step(event.key === 'ArrowLeft' ? -1 : 1);
                var dot = dots[current];
                if (dot && root.contains(document.activeElement) && document.activeElement.classList.contains('hero-dot')) {
                    dot.focus();
                }
                event.preventDefault();
            }
        });
        document.addEventListener('visibilitychange', start);

        // A swipe on a phone: sideways by more than SWIPE pixels, and more sideways than down.
        var x0 = null;
        var y0 = 0;
        root.addEventListener('touchstart', function (event) {
            x0 = event.touches[0].clientX;
            y0 = event.touches[0].clientY;
        }, { passive: true });
        root.addEventListener('touchend', function (event) {
            if (x0 === null || usable() < 2) {
                return;
            }
            var dx = event.changedTouches[0].clientX - x0;
            var dy = event.changedTouches[0].clientY - y0;
            x0 = null;
            if (Math.abs(dx) > SWIPE && Math.abs(dx) > Math.abs(dy)) {
                step(dx < 0 ? 1 : -1);
                start();
            }
        }, { passive: true });

        start();
    });
})();

/*
 * Back from the payment page before Banij has confirmed the payment: follow
 * the order (its status only, from this shop's own server, which asks Banij)
 * and reload once it moves. Twenty looks, three seconds apart and then slower;
 * after that the page says it is still being confirmed and stops asking. A
 * browser return is never taken as the payment: only Banij's answer is.
 */
(function () {
    'use strict';

    var box = document.querySelector('[data-order-poll]');
    if (!box || !window.fetch) {
        return;
    }

    var url = box.getAttribute('data-order-poll');
    var was = box.getAttribute('data-order-status');
    var tries = 0;
    var MAX = 20;

    var next = function () {
        if (tries >= MAX) {
            box.textContent = box.getAttribute('data-still') || box.textContent;
            return;
        }
        window.setTimeout(look, tries < 10 ? 3000 : 6000);
    };

    var look = function () {
        tries++;
        window.fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' })
            .then(function (response) { return response.ok ? response.json() : null; })
            .then(function (answer) {
                if (answer && answer.status && answer.status !== was) {
                    // Moved on (paid, or the payment ended): the page shows where it stands.
                    var here = new URL(window.location.href);
                    here.searchParams.delete('payment');
                    window.location.replace(here.pathname + here.search);
                    return;
                }
                next();
            }, next);
    };

    next();
})();
