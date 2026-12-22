(() => {
  'use strict';
  const datePlus = (day, offset) => {
    const date = new Date(day + 'T00:00:00Z');
    date.setUTCDate(date.getUTCDate() + offset);
    return date.toISOString().slice(0, 10);
  };
  const button = (label, action) => {
    const el = document.createElement('button');
    el.type = 'button';
    el.setAttribute('aria-label', label);
    el.addEventListener('click', action);
    return el;
  };
  function add(parent, tag, content) {
    const el = document.createElement(tag);
    el.textContent = content;
    parent.append(el);
  }
  const shortDate = day => day.short + ', ' + day.month.split(' ')[0].slice(0, 3) + ' ' + day.number;
  const offsetText = offset => 'UTC' + offset.replace('-', '−');
  const stamp = slot => slot.time + ' (' + offsetText(slot.offset) + ')';
  const available = slot => slot.status === 'available';

  function mount(root) {
    const get = name => root.querySelector('[data-' + name + ']');
    const write = (name, value) => { get(name).textContent = value; };
    const session = get('session');
    const person = get('person');
    const slip = get('slip');
    const route = path => new URL(root.dataset.bookflow + path);
    let calendar, day, chosen, pending = false, saving = false, request = 0;
    const alert = (message, retry = false) => {
      write('reason', message);
      get('options').replaceChildren();
      get('retry').hidden = !retry;
      get('error').hidden = false;
      get('error').focus();
    };

    function syncSlip() {
      const current = calendar.sessions[session.value];
      const length = calendar.minutes[session.value];
      write('title', current.title + ' · ' + length + ' min');
      write('who', calendar.people[person.value]);
      write('date', shortDate(day) + ', ' + day.date.slice(0, 4));
      write('price', '$' + current.price);
      const time = get('time');
      time.textContent = chosen ? chosen.time + ' – ' + chosen.finish.split(' ').slice(0, 2).join(' ') : 'Choose a time';
      time.classList.toggle('bf-muted', !chosen);
      if (chosen) {
        const endOffset = chosen.finish.split(' ')[2];
        if (endOffset !== chosen.offset) time.textContent = stamp(chosen) + ' – ' + chosen.finish;
        add(time, 'small', calendar.zone + ' · ' + offsetText(chosen.offset));
      }
      write('summary', shortDate(day) + '  ·  ' + (chosen ? stamp(chosen) : 'Choose a time') + '  ·  $' + current.price);
      get('summary').hidden = false;
      get('submit').disabled = !chosen || pending || saving;
      write('mail', calendar.preview ? 'Local demo · confirmation in staff mail preview' :
        'Your email will include a cancellation link.');
    }

    function choose(slot, moveFocus = false) {
      chosen = slot;
      get('error').hidden = true;
      for (const el of root.querySelectorAll('[data-start]')) {
        const selected = Number(el.dataset.start) === slot.start;
        el.setAttribute('aria-pressed', String(selected));
        el.querySelector('span').textContent = selected ? '✓' : '';
        if (selected && moveFocus) el.focus();
      }
      syncSlip();
      write('live', day.label + ', ' + stamp(slot) + ' selected. Add your name and email to confirm.');
    }

    function displayDay(next, focus = false) {
      day = next;
      chosen = null;
      get('today').disabled = day.date === calendar.today;
      get('error').hidden = true;
      for (const el of get('days').children) {
        const selected = el.dataset.day === day.date;
        el.setAttribute('aria-pressed', String(selected));
        if (focus && selected) el.focus();
      }
      const offsets = [...new Set(day.slots.map(slot => offsetText(slot.offset)))];
      const location = calendar.zone.split('/').at(-1).replaceAll('_', ' ');
      write('zone', location + (offsets.length ? '  ·  ' + offsets.join(' / ') : ''));
      for (const group of root.querySelectorAll('[data-group]')) {
        const rows = day.slots.filter(slot => slot.period === group.dataset.group);
        group.hidden = !rows.length;
        const holder = group.querySelector('.bf-slots');
        holder.replaceChildren();
        for (const slot of rows) {
          const label = day.label + ', ' + stamp(slot) + ', ' + slot.status;
          const el = button(label, () => choose(slot));
          el.className = 'bf-' + slot.status;
          el.disabled = !available(slot);
          add(el, 'b', slot.time);
          if (offsets.length > 1) add(el, 'small', offsetText(slot.offset));
          if (el.disabled) {
            add(el, 'small', slot.status === 'taken' ? 'Taken' : 'Closed');
          } else {
            el.dataset.start = slot.start;
            el.setAttribute('aria-pressed', 'false');
            add(el, 'span', '');
            el.lastChild.setAttribute('aria-hidden', 'true');
          }
          holder.append(el);
        }
      }
      const count = day.slots.filter(available).length;
      get('empty').hidden = count > 0;
      const empty = (day.closed ? 'Studio closed.' : 'No times left.') + ' Choose another day.';
      write('empty', empty);
      write('live', day.label + '. ' + (count ? count + ' available times.' : empty));
      syncSlip();
    }

    function render(data, target, focus) {
      const sessionKey = session.value || 'portrait';
      const personId = person.value || '1';
      calendar = data;
      session.replaceChildren();
      for (const [key, value] of Object.entries(data.sessions)) {
        session.add(new Option(value.title + ' · ' + data.minutes[key] + ' min · $' + value.price, key));
      }
      person.replaceChildren();
      for (const [key, name] of Object.entries(data.people)) person.add(new Option(name, key));
      session.value = sessionKey;
      person.value = personId;
      const first = data.days[0];
      const last = data.days.at(-1);
      const month = first.month === last.month ? first.month :
        (first.date.slice(0, 4) === last.date.slice(0, 4) ? first.month.split(' ')[0] : first.month) + ' – ' + last.month;
      write('month', month);
      get('prev').disabled = first.date === data.today;
      get('next').disabled = last.date === data.last;
      get('days').replaceChildren();
      for (const d of data.days) {
        const state = d.closed ? 'Closed' : d.slots.some(available) ? '' : 'Full';
        const el = button(d.label + (state ? ', ' + state : ''), () => displayDay(d));
        el.dataset.day = d.date;
        if (d.date === data.today) el.setAttribute('aria-current', 'date');
        add(el, 'span', d.short);
        add(el, 'strong', d.number);
        if (state) el.className = 'bf-unavailable';
        add(el, 'small', state || (first.month !== last.month ? d.month.slice(0, 3) : ''));
        get('days').append(el);
      }
      get('layout').hidden = false;
      const active = data.days.find(d => d.date === target) ||
        data.days.find(d => d.date > data.today && d.slots.some(available)) ||
        data.days.find(d => d.slots.some(available)) || first;
      displayDay(active, focus);
    }

    async function load(first = '', target = '', focus = false) {
      const ticket = ++request;
      pending = true;
      chosen = null;
      get('layout').inert = true;
      get('submit').disabled = true;
      get('error').hidden = true;
      write('live', 'Checking studio hours…');
      const url = route('availability');
      if (first) url.searchParams.set('first', first);
      url.searchParams.set('person', person.value || '1');
      url.searchParams.set('session', session.value || 'portrait');
      try {
        const response = await fetch(url, {cache: 'no-store', credentials: 'omit'});
        const data = await response.json();
        if (ticket !== request) return false;
        if (!response.ok) throw new Error(data.message);
        pending = false;
        get('layout').inert = false;
        render(data, target, focus);
        return true;
      } catch {
        if (ticket !== request) return false;
        write('live', '');
        alert('We could not load studio hours. Please reload the times.', true);
        return false;
      }
    }

    async function recover(result) {
      if (!await load(calendar.days[0].date, day.date)) return;
      alert(result.message);
      const holder = get('options');
      if (result.choices.length) add(holder, 'p', 'Nearest available times');
      for (const suggestion of result.choices) {
        const el = button(suggestion.label + ', ' + stamp(suggestion), async () => {
          if (!await load(suggestion.date, suggestion.date)) return;
          const replacement = day.slots.find(s => s.start === suggestion.start && available(s));
          if (replacement) choose(replacement, true);
          else alert('That time was just booked. Select another time below.');
        });
        el.textContent = suggestion.label.split(', ').slice(0, 2).join(', ') + ' · ' + stamp(suggestion);
        holder.append(el);
      }
    }

    slip.addEventListener('submit', async event => {
      event.preventDefault();
      if (pending || saving || !chosen) return;
      saving = true;
      get('layout').inert = true;
      get('submit').disabled = true;
      get('error').hidden = true;
      write('live', 'Confirming your appointment…');
      const details = {
        session: session.value, person: Number(person.value), minutes: calendar.minutes[session.value],
        start: chosen.start, offset: chosen.offset, name: get('name').value, email: get('email').value
      };
      try {
        const response = await fetch(route('book'), {
          method: 'POST', credentials: 'omit', headers: {'Content-Type': 'application/json', 'X-BookFlow': '1'},
          body: JSON.stringify(details)
        });
        const result = await response.json();
        if (response.status === 409) {
          await recover(result);
          return;
        }
        if (!response.ok) {
          alert(result.message || 'Check your booking information.');
          return;
        }
        get('layout').hidden = true;
        get('summary').hidden = true;
        write('confirmed', get('title').textContent + ' with ' + get('who').textContent + ' · ' + get('price').textContent
          + '. ' + day.label + ' at ' + stamp(chosen) + ' · ' + calendar.zone + '.');
        write('delivery', !result.sent ? 'Your session is saved. The confirmation failed. Contact the studio for help.' :
          result.preview ? 'Local demo: your confirmation and cancellation link are in the staff mail preview.' :
          'Check your email for the confirmation and a single-use cancellation link.');
        slip.reset();
        get('done').hidden = false;
        get('done').focus();
      } catch {
        alert('We could not verify the result. Check your confirmation or contact the studio before retrying.');
      } finally {
        saving = false;
        if (!pending) get('layout').inert = false;
        get('submit').disabled = !chosen || pending;
        write('live', '');
      }
    });

    for (const field of [person, session]) {
      field.addEventListener('change', async () => {
        if (await load(calendar.days[0].date, day.date)) field.focus({preventScroll: true});
      });
    }
    get('next').onclick = () => load(datePlus(calendar.days[0].date, 7), '', true);
    get('prev').onclick = () => {
      const previous = datePlus(calendar.days[0].date, -7);
      load(previous < calendar.today ? calendar.today : previous, '', true);
    };
    get('today').onclick = () => load('', calendar.today, true);
    get('retry').onclick = () => load('', '', true);
    get('another').onclick = () => {
      get('done').hidden = true;
      load('', '', true);
    };
    load();
  }
  document.querySelectorAll('[data-bookflow]').forEach(mount);
})();
