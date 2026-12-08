{{--
    Предложение скидки по промокоду: карточка, которая сворачивается в ярлык.
    Страницу не перекрывает и не затемняет. Логика — public/js/promo.js,
    стили — public/assets/styles/promo.css.

    $position: 'top' — справа под шапкой (главная: низ экрана занят формой поиска),
               иначе — в левом нижнем углу.
    $cta:      текст кнопки.
    $ctaShort: он же для телефона, где кнопка стоит в одной строке с промокодом.
--}}
@php
    $promoCode = 'PREMIER';
    $promoDiscount = '7%';
@endphp
<aside
    class="promo @if(($position ?? null) === 'top') promo_top @endif"
    id="promo"
    data-code="{{ $promoCode }}"
    aria-label="Скидка по промокоду"
    hidden
>
    <button class="promo__tab" type="button" aria-controls="promo-card" aria-expanded="false">
        <span class="promo__tab-value">−{{ $promoDiscount }}</span>
        <span class="promo__tab-text">по промокоду</span>
    </button>

    <div class="promo__card" id="promo-card">
        <button class="promo__close" type="button" aria-label="Свернуть">
            <svg width="14" height="14" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                <path d="M3 17L17 3M3 3L17 17" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
            </svg>
        </button>

        <div class="promo__head">
            <div class="promo__value">−{{ $promoDiscount }}</div>
            <p class="promo__text">
                <span class="promo__title">Скидка по&nbsp;промокоду</span>
                <span class="promo__subtitle">при бронировании номера</span>
            </p>
        </div>

        <button class="promo__code" type="button" aria-label="Скопировать промокод {{ $promoCode }}">
            <span class="promo__code-value">{{ $promoCode }}</span>
            <span class="promo__code-action">
                <svg class="promo__code-icon promo__code-icon_copy" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                    <rect x="5.7" y="5.7" width="8.6" height="8.6" stroke="currentColor" stroke-width="1.2"/>
                    <path d="M10.3 3.5v-2H1.5v8.8h2" stroke="currentColor" stroke-width="1.2"/>
                </svg>
                <svg class="promo__code-icon promo__code-icon_done" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                    <path d="M2.5 8.5l3.5 3.5 7.5-8" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="promo__code-action-text" aria-live="polite">Копировать</span>
            </span>
        </button>

        <a class="btn-primary promo__cta" href="/booking?promo-code-plain={{ $promoCode }}">
            <span class="promo__cta-full">{{ $cta ?? 'Забронировать со скидкой' }}</span>
            <span class="promo__cta-short">{{ $ctaShort ?? 'Забронировать' }}</span>
        </a>

        <p class="promo__note">По кнопке промокод применится автоматически</p>
    </div>
</aside>
