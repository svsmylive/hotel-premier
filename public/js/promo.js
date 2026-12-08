// Предложение скидки по промокоду (resources/views/partials/promo.blade.php).
//
// Два состояния: раскрытая карточка и свёрнутый ярлык. Карточка сама
// раскрывается один раз за визит и сама же сворачивается — ярлык остаётся на
// экране, так что вернуться к промокоду можно в любой момент.

const SEEN_KEY = 'promo_seen';
const AUTO_OPEN_DELAY_MS = 1500;
const AUTO_COLLAPSE_MS = 15_000;
const COPIED_LABEL_MS = 2000;

// Параметр модуля бронирования TravelLine, который применяет промокод сам,
// без ручного ввода в форме.
const PROMO_PARAM = 'promo-code-plain';

const promo = document.getElementById('promo');

// Промокод уже применён — предлагать его второй раз незачем.
if (promo && !new URLSearchParams(location.search).has(PROMO_PARAM)) {
  init(promo);
}

function init(promo) {
  const code = promo.dataset.code;
  const tab = promo.querySelector('.promo__tab');
  const closeButton = promo.querySelector('.promo__close');

  let autoCollapse = null;

  const setOpen = open => {
    clearTimeout(autoCollapse);
    promo.classList.toggle('promo_open', open);
    tab.setAttribute('aria-expanded', String(open));
  };

  initCopyButton(promo, code);
  initCtaLink(promo, code);

  tab.addEventListener('click', () => setOpen(true));
  closeButton.addEventListener('click', () => setOpen(false));

  document.addEventListener('keydown', event => {
    if (event.key === 'Escape') setOpen(false);
  });

  // Нажатие мимо карточки сворачивает её. Событие не отменяем, поэтому оно
  // сразу доходит до того, на что нажали (например, до формы бронирования).
  document.addEventListener('pointerdown', event => {
    if (!promo.contains(event.target)) setOpen(false);
  });

  // Форма бронирования TravelLine живёт в iframe, и нажатия внутри неё до
  // страницы не доходят. Зато окно теряет фокус — сворачиваемся и тогда.
  window.addEventListener('blur', () => {
    if (document.activeElement?.tagName === 'IFRAME') setOpen(false);
  });

  // Гость взаимодействует с карточкой — не сворачиваем её под рукой.
  promo.addEventListener('pointerdown', () => clearTimeout(autoCollapse));

  promo.hidden = false;

  if (!wasSeen()) {
    setTimeout(() => {
      setOpen(true);
      markSeen();
      autoCollapse = setTimeout(() => setOpen(false), AUTO_COLLAPSE_MS);
    }, AUTO_OPEN_DELAY_MS);
  }
}

function initCopyButton(promo, code) {
  const button = promo.querySelector('.promo__code');
  const label = promo.querySelector('.promo__code-action-text');
  const defaultText = label.textContent;
  let resetLabel = null;

  button.addEventListener('click', async () => {
    const copied = await copyToClipboard(code);

    label.textContent = copied ? 'Скопировано' : 'Не удалось';
    button.classList.toggle('promo__code_copied', copied);

    clearTimeout(resetLabel);
    resetLabel = setTimeout(() => {
      label.textContent = defaultText;
      button.classList.remove('promo__code_copied');
    }, COPIED_LABEL_MS);
  });
}

// Кнопка ведёт на бронирование с уже применённым промокодом. На самой странице
// бронирования сохраняем текущие параметры поиска — иначе сбросится выбор номера.
function initCtaLink(promo, code) {
  const cta = promo.querySelector('.promo__cta');
  const url = new URL(cta.getAttribute('href'), location.origin);

  if (location.pathname === url.pathname) {
    new URLSearchParams(location.search).forEach((value, key) => {
      if (key !== PROMO_PARAM) url.searchParams.set(key, value);
    });
  }

  url.searchParams.set(PROMO_PARAM, code);
  cta.href = url.pathname + url.search;
}

async function copyToClipboard(text) {
  try {
    // navigator.clipboard недоступен вне https и в части мобильных браузеров.
    if (navigator.clipboard?.writeText) {
      await navigator.clipboard.writeText(text);
      return true;
    }
  } catch {
    // Падаем в запасной вариант ниже.
  }

  const input = document.createElement('textarea');
  input.value = text;
  input.setAttribute('readonly', '');
  input.style.position = 'fixed';
  input.style.opacity = '0';
  document.body.appendChild(input);

  try {
    input.select();
    input.setSelectionRange(0, text.length);
    return document.execCommand('copy');
  } catch {
    return false;
  } finally {
    input.remove();
  }
}

// sessionStorage живёт, пока открыта вкладка: карточка раскрывается сама один
// раз за визит, а не на каждой странице. В приватном режиме старых Safari
// хранилище недоступно — тогда просто не запоминаем.
function wasSeen() {
  try {
    return sessionStorage.getItem(SEEN_KEY) === '1';
  } catch {
    return false;
  }
}

function markSeen() {
  try {
    sessionStorage.setItem(SEEN_KEY, '1');
  } catch {
    // Не запомнили — не страшно.
  }
}
