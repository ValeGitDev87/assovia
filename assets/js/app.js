// Chiede conferma prima di inviare i moduli che hanno l'attributo data-confirm.
// Nei moduli con data-busy il pulsante si blocca e mostra un messaggio: evita invii doppi durante le operazioni lente.
document.addEventListener('submit', function (event) {
  var form = event.target;
  // Azioni che non si annullano (data-prompt): bisogna scrivere una parola, un clic per sbaglio non basta.
  var question = form.getAttribute('data-prompt');
  if (question) {
    var word = form.getAttribute('data-prompt-word') || '';
    var answer = window.prompt(question);
    if (answer === null || answer.trim().toUpperCase() !== word) {
      event.preventDefault();
      if (answer !== null) window.alert('Non hai scritto ' + word + ': non ho cancellato niente.');
      return;
    }
    var field = form.querySelector('input[name="conferma"]');
    if (field) field.value = word;
  }
  var message = form.getAttribute('data-confirm');
  if (message && !window.confirm(message)) {
    event.preventDefault();
    return;
  }
  var busy = form.getAttribute('data-busy');
  if (busy) {
    var button = form.querySelector('button[type="submit"]');
    if (button) {
      // Il blocco avviene dopo l'invio, altrimenti il browser non manderebbe il modulo.
      window.setTimeout(function () {
        button.disabled = true;
        button.textContent = busy;
      }, 0);
    }
  }
});

// Parti di un modulo che servono solo con una certa scelta: data-show-when="nome=valore".
// Senza JavaScript restano visibili, quindi il modulo funziona comunque.
(function () {
  var blocks = document.querySelectorAll('[data-show-when]');
  if (!blocks.length) return;
  function update() {
    blocks.forEach(function (block) {
      var rule = block.getAttribute('data-show-when').split('=');
      var form = block.closest('form') || document;
      // Funziona con i pulsanti di scelta (radio) e con le tendine (select).
      var select = form.querySelector('select[name="' + rule[0] + '"]');
      var checked = select || form.querySelector('input[name="' + rule[0] + '"]:checked');
      block.hidden = !checked || checked.value !== rule[1];
    });
  }
  document.addEventListener('change', update);
  update();
})();

// Pagine Live (data-autorefresh="secondi"): si ricaricano da sole, ma solo quando sono in primo piano.
(function () {
  var holder = document.querySelector('[data-autorefresh]');
  if (!holder) return;
  var seconds = parseInt(holder.getAttribute('data-autorefresh'), 10);
  if (!(seconds >= 15)) return;
  var due = Date.now() + seconds * 1000;
  function check() {
    // Non si ricarica mentre si sta scrivendo in un filtro.
    var typing = document.activeElement && document.activeElement.tagName === 'INPUT';
    if (document.visibilityState === 'visible' && !typing && Date.now() >= due) window.location.reload();
  }
  window.setInterval(check, 5000);
  document.addEventListener('visibilitychange', check);
})();

// Filtri automatici fatti dal server (ricariche, che sono tante e divise in pagine): <form data-autosubmit>.
// Si scrive nelle caselle e dopo una breve pausa la pagina si aggiorna da sola, senza pulsante "Filtra".
(function () {
  var form = document.querySelector('form[data-autosubmit]');
  if (!form) return;
  var key = 'assovia-filtro:' + window.location.pathname;
  var timer = null;
  var fields = Array.prototype.slice.call(document.querySelectorAll('input[type="search"]')).filter(function (input) {
    return input.form === form;
  });
  function send(input) {
    try { window.sessionStorage.setItem(key, input.name); } catch (e) { /* senza memoria del browser si perde solo il cursore */ }
    // Le caselle vuote non finiscono nell'indirizzo.
    fields.forEach(function (field) { if (field.value.trim() === '') field.disabled = true; });
    form.submit();
  }
  fields.forEach(function (input) {
    input.addEventListener('input', function () {
      window.clearTimeout(timer);
      timer = window.setTimeout(function () { send(input); }, 600);
    });
    input.addEventListener('keydown', function (event) {
      if (event.key !== 'Enter') return;
      event.preventDefault();
      window.clearTimeout(timer);
      send(input);
    });
  });
  // Dopo l'aggiornamento si torna nella casella in cui si stava scrivendo, con il cursore in fondo.
  var last = null;
  try { last = window.sessionStorage.getItem(key); window.sessionStorage.removeItem(key); } catch (e) { last = null; }
  fields.forEach(function (input) {
    if (input.name !== last) return;
    input.focus();
    var end = input.value.length;
    try { input.setSelectionRange(end, end); } catch (e) { /* alcuni tipi di casella non lo permettono */ }
  });
})();

// Filtri automatici nelle tabelle (<table data-autofilter>), come il filtro di Excel:
// sotto ogni titolo una casella; si scrive e restano solo le righe che contengono quel testo.
// Nelle colonne di numeri si può scrivere anche >100, <20, >=50. "Azzera filtri" toglie tutto.
(function () {
  function normalize(text) {
    return text.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/\s+/g, ' ').trim();
  }
  // Primo numero scritto all'italiana nella cella (1.234,5 → 1234.5).
  function numberIn(text) {
    var match = text.match(/-?\d[\d.]*(,\d+)?/);
    return match ? parseFloat(match[0].replace(/\./g, '').replace(',', '.')) : null;
  }
  function matches(cellText, term) {
    var comparison = term.match(/^(>=|<=|>|<|=)\s*(-?[\d.,]+)$/);
    if (comparison) {
      var value = numberIn(cellText);
      var limit = parseFloat(comparison[2].replace(/\./g, '').replace(',', '.'));
      if (value === null || isNaN(limit)) return false;
      switch (comparison[1]) {
        case '>': return value > limit;
        case '<': return value < limit;
        case '>=': return value >= limit;
        case '<=': return value <= limit;
        default: return value === limit;
      }
    }
    return normalize(cellText).indexOf(term) !== -1;
  }

  document.querySelectorAll('table[data-autofilter]').forEach(function (table, tableIndex) {
    if (!table.tHead || !table.tBodies.length) return;
    var titles = table.tHead.rows[0].cells;
    var rows = Array.prototype.slice.call(table.tBodies[0].rows);
    var key = 'assovia-tabella:' + window.location.pathname + ':' + tableIndex;
    var filterRow = document.createElement('tr');
    filterRow.className = 'filter-row';
    var inputs = [];
    for (var i = 0; i < titles.length; i++) {
      var cell = document.createElement('th');
      var input = document.createElement('input');
      input.type = 'search';
      input.autocomplete = 'off';
      input.placeholder = titles[i].classList.contains('num') ? 'es. >100' : 'Filtra…';
      input.setAttribute('aria-label', 'Filtra la colonna ' + titles[i].textContent.trim());
      // Le colonne dei pulsanti (titolo nascosto) non si filtrano: la casella resta fuori dalla pagina, sempre vuota.
      if (!titles[i].querySelector('.sr-only') && titles[i].textContent.trim() !== '') cell.appendChild(input);
      filterRow.appendChild(cell);
      inputs.push(input);
    }
    // Testo di una cella come lo vede chi guarda: di una tendina conta solo la voce scelta.
    function cellText(cell) {
      var select = cell.querySelector('select');
      return select && select.selectedIndex >= 0 ? select.options[select.selectedIndex].text : cell.textContent;
    }
    table.tHead.appendChild(filterRow);

    var bar = document.createElement('div');
    bar.className = 'filter-bar';
    var info = document.createElement('span');
    info.className = 'muted';
    var reset = document.createElement('button');
    reset.type = 'button';
    reset.className = 'btn btn-quiet btn-small';
    reset.textContent = 'Azzera filtri';
    bar.appendChild(info);
    bar.appendChild(reset);
    var anchor = table.closest('.table-wrap') || table;
    anchor.parentNode.insertBefore(bar, anchor);

    function apply() {
      var terms = inputs.map(function (field) { return normalize(field.value); });
      var active = terms.some(function (term) { return term !== ''; });
      var shown = 0;
      rows.forEach(function (row) {
        var visible = terms.every(function (term, index) {
          return term === '' || (row.cells[index] !== undefined && matches(cellText(row.cells[index]), term));
        });
        row.hidden = !visible;
        if (visible) shown++;
      });
      reset.hidden = !active;
      info.textContent = active
        ? shown + (shown === 1 ? ' riga' : ' righe') + ' su ' + rows.length
        : 'Scrivi nelle caselle sotto i titoli per filtrare.';
      // Le pagine Live si ricaricano da sole: i filtri restano.
      try { window.sessionStorage.setItem(key, JSON.stringify(inputs.map(function (field) { return field.value; }))); } catch (e) { /* niente */ }
    }
    try {
      var saved = JSON.parse(window.sessionStorage.getItem(key) || '[]');
      inputs.forEach(function (field, index) { if (typeof saved[index] === 'string') field.value = saved[index]; });
    } catch (e) { /* filtri salvati non leggibili: si parte vuoti */ }
    inputs.forEach(function (field) { field.addEventListener('input', apply); });
    reset.addEventListener('click', function () {
      inputs.forEach(function (field) { field.value = ''; });
      apply();
      inputs[0].focus();
    });
    apply();
  });
})();

// Procedura guidata, passo 1: anteprima della tessera con nome, colore, logo e modello scelti, prima di salvare.
(function () {
  var form = document.querySelector('form[data-brand-preview]');
  if (!form) return;
  var holders = Array.prototype.slice.call(form.querySelectorAll('.template-preview, [data-big-preview]'));
  // Testo scuro o chiaro sopra il colore: stessa regola del server (Brand::readableTextOn).
  function textOn(hex) {
    var r = parseInt(hex.substr(1, 2), 16), g = parseInt(hex.substr(3, 2), 16), b = parseInt(hex.substr(5, 2), 16);
    return (0.299 * r + 0.587 * g + 0.114 * b) / 255 > 0.6 ? '#0B1E3A' : '#FFFFFF';
  }
  var color = form.querySelector('[data-preview-input="color"]');
  if (color) {
    color.addEventListener('input', function () {
      if (!/^#[0-9a-fA-F]{6}$/.test(color.value)) return;
      [document.documentElement].concat(holders).forEach(function (element) {
        element.style.setProperty('--brand', color.value);
        element.style.setProperty('--on-brand', textOn(color.value));
      });
    });
  }
  var name = form.querySelector('[data-preview-input="name"]');
  if (name) {
    name.addEventListener('input', function () {
      form.querySelectorAll('[data-preview-name]').forEach(function (element) { element.textContent = name.value; });
    });
  }
  var objectUrl = null;
  function showLogo(url) {
    form.querySelectorAll('.t-logo-img').forEach(function (img) {
      if (url) img.src = url;
      img.hidden = !url;
    });
    form.querySelectorAll('.t-initials').forEach(function (span) { span.hidden = !!url; });
  }
  var firstLogo = form.querySelector('.t-logo-img');
  var savedLogo = firstLogo && !firstLogo.hidden ? firstLogo.getAttribute('src') : '';
  var logo = form.querySelector('[data-preview-input="logo"]');
  var remove = form.querySelector('input[name="remove_logo"]');
  if (logo) {
    logo.addEventListener('change', function () {
      if (objectUrl) URL.revokeObjectURL(objectUrl);
      objectUrl = logo.files && logo.files[0] ? URL.createObjectURL(logo.files[0]) : null;
      if (objectUrl && remove) remove.checked = false;
      showLogo(objectUrl || (remove && remove.checked ? '' : savedLogo));
    });
  }
  if (remove) {
    remove.addEventListener('change', function () { showLogo(remove.checked ? '' : (objectUrl || savedLogo)); });
  }
  var big = form.querySelector('[data-big-preview] [data-tessera]');
  form.querySelectorAll('input[name="card_template"]').forEach(function (radio) {
    radio.addEventListener('change', function () {
      if (big && radio.checked) big.className = 'tessera tessera-' + radio.value;
    });
  });
})();

// Procedura guidata, passo 2: anteprima dell'albero con i livelli scelti.
(function () {
  var form = document.querySelector('form[data-levels-form]');
  if (!form) return;
  var preview = form.querySelector('[data-levels-preview]');
  var examples = ['Roma', 'Ostia', 'Lido', 'Gruppo A'];
  var names = form.querySelectorAll('input[name="level_name[]"]');
  var plurals = form.querySelectorAll('input[name="level_plural[]"]');
  function chosenLevels() {
    var radio = form.querySelector('input[name="preset"]:checked');
    if (!radio) return [];
    var levels = JSON.parse(radio.getAttribute('data-levels') || 'null');
    if (levels) return levels;
    var custom = [];
    for (var i = 0; i < names.length; i++) {
      if (names[i].value.trim() === '') break;
      custom.push([names[i].value.trim(), plurals[i].value.trim()]);
    }
    return custom;
  }
  function draw() {
    var root = document.createElement('li');
    root.textContent = 'La tua associazione';
    var parent = root;
    chosenLevels().forEach(function (level, index) {
      var list = document.createElement('ul');
      var item = document.createElement('li');
      item.textContent = level[0] + ' ' + examples[index];
      list.appendChild(item);
      parent.appendChild(list);
      parent = item;
    });
    preview.replaceChildren(root);
  }
  form.querySelectorAll('input[name="preset"]').forEach(function (radio) {
    radio.addEventListener('change', function () {
      var levels = JSON.parse(radio.getAttribute('data-levels') || 'null');
      // Un modello pronto riempie anche le righe di "Personalizzata", così si parte da lì per modificarlo.
      if (levels) {
        for (var i = 0; i < names.length; i++) {
          names[i].value = levels[i] ? levels[i][0] : '';
          plurals[i].value = levels[i] ? levels[i][1] : '';
        }
      }
      draw();
    });
  });
  form.addEventListener('input', draw);
  draw();
})();

// Ricerca del comune mentre si scrive: <div data-geo-search="indirizzo"> con la casella di testo e il campo nascosto dell'id.
(function () {
  document.querySelectorAll('[data-geo-search]').forEach(function (box) {
    var url = box.getAttribute('data-geo-search');
    var input = box.querySelector('input[type="text"]');
    var hidden = box.querySelector('input[type="hidden"]');
    var list = box.querySelector('.geo-results');
    var timer = null;
    var active = -1;
    var request = 0;
    function close() {
      list.hidden = true;
      input.setAttribute('aria-expanded', 'false');
      active = -1;
    }
    function choose(item) {
      input.value = item.textContent;
      hidden.value = item.getAttribute('data-id');
      close();
    }
    function highlight(index) {
      var items = list.querySelectorAll('li[data-id]');
      if (!items.length) return;
      active = (index + items.length) % items.length;
      items.forEach(function (item, i) { item.setAttribute('aria-selected', i === active ? 'true' : 'false'); });
      items[active].scrollIntoView({ block: 'nearest' });
    }
    function search() {
      var term = input.value.trim();
      if (term.length < 2) { close(); return; }
      var mine = ++request;
      fetch(url + '?q=' + encodeURIComponent(term), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (response) { return response.ok ? response.json() : { results: [] }; })
        .then(function (data) {
          if (mine !== request) return;
          list.replaceChildren();
          (data.results || []).forEach(function (result) {
            var item = document.createElement('li');
            item.setAttribute('role', 'option');
            item.setAttribute('data-id', result.id);
            item.textContent = result.label;
            list.appendChild(item);
          });
          if (!list.children.length) {
            var empty = document.createElement('li');
            empty.className = 'geo-empty';
            empty.textContent = 'Nessun comune trovato';
            list.appendChild(empty);
          }
          list.hidden = false;
          input.setAttribute('aria-expanded', 'true');
          active = -1;
        })
        .catch(function () { close(); });
    }
    input.addEventListener('input', function () {
      hidden.value = '';
      window.clearTimeout(timer);
      timer = window.setTimeout(search, 250);
    });
    input.addEventListener('keydown', function (event) {
      if (list.hidden) return;
      if (event.key === 'ArrowDown') { event.preventDefault(); highlight(active + 1); }
      else if (event.key === 'ArrowUp') { event.preventDefault(); highlight(active - 1); }
      else if (event.key === 'Enter' && active >= 0) { event.preventDefault(); choose(list.querySelectorAll('li[data-id]')[active]); }
      else if (event.key === 'Escape') { close(); }
    });
    // mousedown e non click: arriva prima che la casella perda il fuoco e chiuda l'elenco.
    list.addEventListener('mousedown', function (event) {
      var item = event.target.closest('li[data-id]');
      if (!item) return;
      event.preventDefault();
      choose(item);
    });
    input.addEventListener('blur', function () { window.setTimeout(close, 150); });
  });
})();

// Struttura ad albero: si apre un solo modulo alla volta ("+ Aggiungi…" o "Modifica") e il cursore va subito sul nome.
(function () {
  var panels = document.querySelectorAll('details.tree-add, details.node-edit');
  panels.forEach(function (panel) {
    panel.addEventListener('toggle', function () {
      if (!panel.open) return;
      panels.forEach(function (other) { if (other !== panel) other.open = false; });
      var name = panel.querySelector('input[name="unit_name"]');
      if (name) name.focus();
    });
  });
  var open = document.querySelector('details.tree-add[open], details.node-edit[open]');
  if (open) open.scrollIntoView({ block: 'center' });
})();

// Ricerca dentro una tendina lunga (es. dove è iscritto il socio): <input data-filter-select="id della tendina">.
// Nasconde le voci che non contengono le parole scritte; la voce già scelta resta sempre.
(function () {
  document.querySelectorAll('[data-filter-select]').forEach(function (input) {
    var select = document.getElementById(input.getAttribute('data-filter-select'));
    if (!select) return;
    input.addEventListener('input', function () {
      var words = input.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
      var firstVisible = null;
      Array.prototype.forEach.call(select.options, function (option) {
        var text = option.textContent.toLowerCase();
        var show = option.selected || words.every(function (word) { return text.indexOf(word) !== -1; });
        option.hidden = !show;
        if (show && !option.selected && !option.disabled && firstVisible === null) firstVisible = option;
      });
      // Se la voce scelta non corrisponde, si propone la prima trovata.
      var current = select.options[select.selectedIndex];
      if (words.length && firstVisible && current && (current.disabled || words.some(function (word) { return current.textContent.toLowerCase().indexOf(word) === -1; }))) {
        firstVisible.selected = true;
      }
    });
  });
})();

// "Seleziona tutte": <input type="checkbox" data-check-all="nome delle caselle">.
(function () {
  document.querySelectorAll('[data-check-all]').forEach(function (master) {
    var name = master.getAttribute('data-check-all');
    master.addEventListener('change', function () {
      document.querySelectorAll('input[type="checkbox"][name="' + name + '"]').forEach(function (box) { box.checked = master.checked; });
    });
  });
})();

// Tessera nell'app: si vede il fronte, "Gira la tessera" mostra il retro. Senza JavaScript si vedono tutti e due.
(function () {
  var holder = document.querySelector('[data-card-flip]');
  var button = document.querySelector('[data-flip-button]');
  if (!holder || !button) return;
  holder.classList.add('is-ready');
  button.hidden = false;
  button.addEventListener('click', function () {
    var flipped = holder.classList.toggle('is-flipped');
    button.setAttribute('aria-pressed', flipped ? 'true' : 'false');
  });
  holder.addEventListener('click', function () { button.click(); });
})();

// Esempi da toccare: <button data-toggle-line="id dell'area di testo" data-line="voce"> aggiunge o toglie una riga.
(function () {
  var buttons = document.querySelectorAll('[data-toggle-line]');
  if (!buttons.length) return;
  function lines(area) {
    return area.value.split(/\r?\n/).map(function (line) { return line.trim(); }).filter(Boolean);
  }
  function same(a, b) { return a.toLowerCase() === b.toLowerCase(); }
  function refresh() {
    buttons.forEach(function (button) {
      var area = document.getElementById(button.getAttribute('data-toggle-line'));
      var present = area && lines(area).some(function (line) { return same(line, button.getAttribute('data-line')); });
      button.setAttribute('aria-pressed', present ? 'true' : 'false');
    });
  }
  buttons.forEach(function (button) {
    var area = document.getElementById(button.getAttribute('data-toggle-line'));
    if (!area) return;
    button.addEventListener('click', function () {
      var value = button.getAttribute('data-line');
      var current = lines(area);
      var kept = current.filter(function (line) { return !same(line, value); });
      if (kept.length === current.length) kept.push(value);
      area.value = kept.join('\n');
      refresh();
    });
    area.addEventListener('input', refresh);
  });
  refresh();
})();

// App installabile (R43): service worker per la pagina "sei offline" e riquadro "Metti l'app sul telefono".
(function () {
  var manifest = document.querySelector('link[rel="manifest"][data-sw]');
  if (manifest && 'serviceWorker' in navigator) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register(manifest.getAttribute('data-sw')).catch(function () {});
    });
  }

  var boxes = document.querySelectorAll('[data-install]');
  if (!boxes.length) return;
  var DISMISS_KEY = 'assovia-install-later';
  var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  if (standalone) return;

  function dismissedRecently() {
    try {
      var at = parseInt(window.localStorage.getItem(DISMISS_KEY) || '0', 10);
      return at > 0 && Date.now() - at < 30 * 24 * 3600 * 1000;
    } catch (error) { return false; }
  }
  function show(kind) {
    boxes.forEach(function (box) {
      if (box.getAttribute('data-install') === 'banner' && dismissedRecently()) return;
      var part = box.querySelector('[data-install-for="' + kind + '"]');
      if (!part) return;
      part.hidden = false;
      box.hidden = false;
    });
  }
  function hideAll() { boxes.forEach(function (box) { box.hidden = true; }); }

  var ua = window.navigator.userAgent;
  var ios = /iphone|ipad|ipod/i.test(ua) || (window.navigator.platform === 'MacIntel' && window.navigator.maxTouchPoints > 1);
  if (ios) show('ios');

  var deferred = null;
  window.addEventListener('beforeinstallprompt', function (event) {
    event.preventDefault();
    deferred = event;
    show('prompt');
  });
  window.addEventListener('appinstalled', hideAll);

  document.querySelectorAll('[data-install-button]').forEach(function (button) {
    button.addEventListener('click', function () {
      if (!deferred) return;
      deferred.prompt();
      deferred.userChoice.then(function (choice) {
        if (choice && choice.outcome === 'accepted') hideAll();
        deferred = null;
      });
    });
  });
  document.querySelectorAll('[data-install-dismiss]').forEach(function (button) {
    button.addEventListener('click', function () {
      try { window.localStorage.setItem(DISMISS_KEY, String(Date.now())); } catch (error) {}
      var box = button.closest('[data-install]');
      if (box) box.hidden = true;
    });
  });
})();
