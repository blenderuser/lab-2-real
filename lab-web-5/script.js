const rows = document.getElementById('rows');
const statusText = document.getElementById('status');
const search = document.getElementById('search');
const region = document.getElementById('region');
const sort = document.getElementById('sort');
let countries = [];

function formatNumber(value) {
  return value === null ? '—' : Number(value).toLocaleString('uk-UA');
}

function addCell(row, content, className = '') {
  const cell = row.insertCell();
  cell.className = className;
  cell.append(content);
}

function render() {
  const query = search.value.trim().toLowerCase();
  const list = countries.filter(c =>
    (!region.value || c.region === region.value) &&
    `${c.name} ${c.capital ?? ''}`.toLowerCase().includes(query));

  list.sort((a, b) => sort.value === 'name'
    ? a.name.localeCompare(b.name)
    : (b[sort.value] ?? 0) - (a[sort.value] ?? 0));

  rows.replaceChildren();
  for (const country of list) {
    const row = rows.insertRow();
    let flag = '—';
    if (country.flag_url) {
      flag = new Image(40, 27);
      flag.loading = 'lazy';
      flag.alt = '';
      flag.src = country.flag_url;
    }
    addCell(row, flag);
    addCell(row, country.name);
    addCell(row, country.capital ?? '—');
    addCell(row, country.region ?? '—');
    addCell(row, formatNumber(country.population), 'num');
    addCell(row, formatNumber(country.area), 'num');
  }
  statusText.textContent = list.length
    ? `Показано: ${list.length} з ${countries.length}`
    : 'Нічого не знайдено. Зміни пошук або регіон.';
}

async function load() {
  try {
    const response = await fetch('/mycountries/v1.1/getcountries');
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    countries = await response.json();
    const regions = [...new Set(countries.map(c => c.region).filter(Boolean))].sort();
    for (const name of regions) region.add(new Option(name, name));
    render();
  } catch (error) {
    statusText.textContent = `Не вдалося завантажити дані (${error.message}). Перевір, чи запущений сервер.`;
  }
}

search.addEventListener('input', render);
region.addEventListener('change', render);
sort.addEventListener('change', render);
load();
