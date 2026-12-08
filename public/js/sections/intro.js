const introVideoContainer = document.querySelector('.intro-section__video');

// Пока видео не готово, на экране фоновая картинка (класс .loading), поэтому
// с видео не спешим: стартуем после полной загрузки страницы, чтобы оно не
// отбирало канал у стилей, шрифтов и формы бронирования. На медленной связи и
// при включённой экономии трафика не грузим вовсе — остаётся картинка.
const connection = navigator.connection;
const isSlowConnection =
  !!connection && (connection.saveData || ['slow-2g', '2g', '3g'].includes(connection.effectiveType));

const startVideo = () => {
  const video = document.createElement('video');

  video.src = '/assets/videos/intro-720.mp4';
  video.loop = true;
  video.muted = true;
  video.autoplay = true;
  video.playsInline = true;

  video.addEventListener('loadeddata', () => {
    introVideoContainer.appendChild(video);
    introVideoContainer.classList.remove('loading');
    video.play().catch(err => {
      console.error('Автоматическое воспроизведение не удалось:', err);
    });
  });

  video.load();
};

if (introVideoContainer && !isSlowConnection) {
  if (document.readyState === 'complete') {
    startVideo();
  } else {
    window.addEventListener('load', startVideo, { once: true });
  }
}
