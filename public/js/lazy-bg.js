// Фоновые фото грузятся, когда блок подходит к экрану. Раньше все картинки
// страницы (около 60 штук, 31 МБ) скачивались сразу при открытии.
//
//   data-bg        — адрес картинки
//   data-bg-small  — облегчённый вариант для телефонов
//   data-bg-manual — не грузить по приближению к экрану: такие картинки скрыты
//                    (другие ракурсы номера) и нужны, только когда гость
//                    заинтересовался блоком — навёл курсор или коснулся
//                    ближайшего родителя с data-bg-scope

const isSmallScreen = window.matchMedia('(max-width: 768px)').matches;

const load = el => {
  const url = (isSmallScreen && el.dataset.bgSmall) || el.dataset.bg;
  if (!url) return;

  el.style.backgroundImage = `url("${url}")`;
  el.removeAttribute('data-bg');
};

const autoLoaded = document.querySelectorAll('[data-bg]:not([data-bg-manual])');

if ('IntersectionObserver' in window) {
  const observer = new IntersectionObserver(
    entries => {
      entries.forEach(entry => {
        if (!entry.isIntersecting) return;
        load(entry.target);
        observer.unobserve(entry.target);
      });
    },
    // Запас, чтобы фото успело загрузиться до того, как блок окажется на экране:
    // по вертикали — при прокрутке, по горизонтали — для соседних слайдов.
    { rootMargin: '600px 800px' }
  );

  autoLoaded.forEach(el => observer.observe(el));
} else {
  autoLoaded.forEach(load);
}

document.querySelectorAll('[data-bg-scope]').forEach(scope => {
  const loadScope = () => scope.querySelectorAll('[data-bg]').forEach(load);

  // pointerenter срабатывает и от мыши, и от касания; touchstart и mouseenter —
  // для старых Safari без Pointer Events.
  ['pointerenter', 'mouseenter', 'touchstart'].forEach(type => {
    scope.addEventListener(type, loadScope, { once: true, passive: true });
  });
});
