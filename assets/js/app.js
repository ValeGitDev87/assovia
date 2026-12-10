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
      var checked = form.querySelector('input[name="' + rule[0] + '"]:checked');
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
