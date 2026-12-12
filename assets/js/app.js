/**
 * Sapphire Luxury Aesthetics - Core Application Script
 * Colombo 05, Sri Lanka | Inspired by World-Class Aesthetic Clinics
 */

const ONLINE_BOOKING_ENABLED = false; // Disabled until Payment Gateway is integrated

function applyBookingDisabledState() {
  if (ONLINE_BOOKING_ENABLED) return;
  const bookingSelectors = [
    '.open-booking-trigger',
    '#modal-t-book-btn',
    '#quiz-book-btn',
    '#modal-reel-treatment-btn'
  ];
  document.querySelectorAll(bookingSelectors.join(',')).forEach(btn => {
    btn.disabled = true;
    btn.setAttribute('aria-disabled', 'true');
    btn.title = 'Online booking coming soon (Payment gateway pending) — Please Call or WhatsApp 077 714 3626';
    btn.classList.add('opacity-50', 'cursor-not-allowed');
    btn.classList.remove('btn-shimmer');
  });
}

document.addEventListener('DOMContentLoaded', () => {
  // Initialize AOS first so no section is ever stuck at opacity: 0
  const modules = [
    initAos,
    initLucide,
    initNavigation,
    initTreatmentsGrid,
    initHomeFeaturedProducts,
    initClinicStories,
    initTreatmentModal,
    initSkinAdvisorQuiz,
    initBookingModal,
    initComparisonSlider,
    initTestimonialsSlider,
    initFaqAccordion,
    initContactForm,
    initSignatureVideos,
    applyBookingDisabledState
  ];
  modules.forEach(fn => {
    try { fn(); } catch (e) { console.error('Init error in ' + fn.name, e); }
  });
});

/* -------------------------------------------------------------------------- */
/* 1. Initialize Icons, Videos & AOS                                          */
/* -------------------------------------------------------------------------- */
function initLucide() {
  if (window.lucide) {
    lucide.createIcons();
  }
}

function initSignatureVideos() {
  const vids = document.querySelectorAll('video.signature-video-bg');
  vids.forEach(v => {
    if (typeof v.play !== 'function') return;
    v.muted = true;
    v.setAttribute('playsinline', '');
    const playPromise = v.play();
    if (playPromise !== undefined) {
      playPromise.catch(() => {
        // Autoplay prevented, retry on first user interaction
        const startPlay = () => {
          v.play();
          document.removeEventListener('click', startPlay);
          document.removeEventListener('touchstart', startPlay);
        };
        document.addEventListener('click', startPlay, { once: true });
        document.addEventListener('touchstart', startPlay, { once: true });
      });
    }
  });
}

function initAos() {
  if (window.AOS) {
    AOS.init({
      duration: 800,
      easing: 'ease-out-cubic',
      once: true,
      offset: 50
    });
  }
}

/* -------------------------------------------------------------------------- */
/* 2. Navigation & Mobile Menu                                               */
/* -------------------------------------------------------------------------- */
function initNavigation() {
  const header = document.getElementById('main-header');
  const mobileMenuBtn = document.getElementById('mobile-menu-btn');
  const mobileMenu = document.getElementById('mobile-menu');
  const closeMobileMenuBtn = document.getElementById('close-mobile-menu');
  const mobileLinks = document.querySelectorAll('.mobile-nav-link');

  // Subtle scroll elevation for crisp pure-white header
  window.addEventListener('scroll', () => {
    if (!header) return;
    if (window.scrollY > 24) {
      header.classList.add('shadow-sm', 'py-2.5');
      header.classList.remove('py-3.5');
    } else {
      header.classList.remove('shadow-sm', 'py-2.5');
      header.classList.add('py-3.5');
    }
  });

  // Mobile drawer toggle
  if (mobileMenuBtn && mobileMenu) {
    mobileMenuBtn.addEventListener('click', () => {
      mobileMenu.classList.remove('translate-x-full');
      document.body.classList.add('overflow-hidden');
    });

    const closeMenu = () => {
      mobileMenu.classList.add('translate-x-full');
      document.body.classList.remove('overflow-hidden');
    };

    if (closeMobileMenuBtn) {
      closeMobileMenuBtn.addEventListener('click', closeMenu);
    }

    mobileLinks.forEach(link => {
      link.addEventListener('click', closeMenu);
    });
  }
}

/* -------------------------------------------------------------------------- */
/* 3. Treatments Showcase & Category Filter                                    */
/* -------------------------------------------------------------------------- */
let liveTreatmentsCache = null;

function getLiveTreatmentsList() {
  if (Array.isArray(liveTreatmentsCache) && liveTreatmentsCache.length > 0) {
    return liveTreatmentsCache;
  }
  return typeof getStoredTreatments === 'function' ? getStoredTreatments() : TREATMENTS_DATA;
}

const TREATMENT_CATEGORIES_META = [
  {
    key: 'skin',
    num: '01',
    title: 'Skin & Facial Aesthetics',
    subtitle: 'HydraFacial, clinical acne & scar revision, melasma care & minor dermatology'
  },
  {
    key: 'laser',
    num: '02',
    title: 'Laser Aesthetics',
    subtitle: 'FDA-cleared ICE-cooling laser hair reduction & Hollywood Carbon Laser Peels'
  },
  {
    key: 'hair',
    num: '03',
    title: 'Hair Restoration (PRP & GFC)',
    subtitle: 'Autologous Platelet-Rich Plasma, Growth Factor Concentrate & scalp detoxification'
  },
  {
    key: 'anti-aging',
    num: '04',
    title: 'Anti-Aging & Injectables',
    subtitle: 'Physician-administered Botox, dermal fillers, Profhilo® & Vampire PRP revitalization'
  },
  {
    key: 'body',
    num: '05',
    title: 'Body & Luxury Wellness',
    subtitle: 'Clinical IV vitamin antioxidant infusions & full-body medical skin polishing'
  }
];

const TREATMENT_GUIDE_LINKS = {
  'hydrafacial-deluxe': 'hydrafacial-colombo.html',
  'clinical-acne-scar': 'acne-treatment-colombo.html',
  'carbon-laser-peel': 'carbon-laser-peel-colombo.html',
  'prp-hair-restoration': 'prp-hair-treatment-colombo.html',
  'gfc-hair-therapy': 'gfc-hair-treatment-colombo.html',
  'triple-laser-hair-removal': 'laser-hair-removal-colombo.html',
  'melasma-pigmentation-therapy': 'melasma-pigmentation-colombo.html',
  'anti-wrinkle-botox-fillers': 'botox-fillers-colombo.html',
  'profhilo-skin-booster': 'botox-fillers-colombo.html',
  'skin-tag-mole-wart-removal': 'skin-tag-removal-colombo.html'
};

function buildTreatmentCard(treatment, index) {
  const card = document.createElement('article');
  card.className = 'clinical-card rounded-2xl overflow-hidden flex flex-col group';
  card.setAttribute('data-aos', 'fade-up');
  card.setAttribute('data-aos-delay', `${(index % 3) * 60}`);

  const guideUrl = TREATMENT_GUIDE_LINKS[treatment.id] || null;
  const waMsg = encodeURIComponent(`Hi Sapphire Luxury Aesthetics, I would like to inquire about "${treatment.name}" with Dr. Indi.`);

  card.innerHTML = `
    <div class="treatment-img-wrap h-52 w-full relative overflow-hidden cursor-pointer" onclick="openTreatmentModal('${treatment.id}')">
      <img src="${treatment.image}" alt="${treatment.name}" class="w-full h-full object-cover" loading="lazy" decoding="async" onerror="this.onerror=null; this.src='Photos/treatments/all treatments.jpg'">
      <div class="absolute top-3 left-3 z-10">
        <span class="treatment-badge text-[10px] font-semibold px-2.5 py-1 rounded-full uppercase tracking-wider shadow-sm">
          ${treatment.tag || 'Doctor Led'}
        </span>
      </div>
      <div class="absolute bottom-3 right-3 z-10 flex items-center gap-1 text-[11px] text-[#1F2428] bg-white/95 px-2.5 py-1 rounded-full border border-[#EAE7E1] font-medium shadow-sm">
        <i data-lucide="clock" class="w-3 h-3 text-[#9F7A38]"></i>
        <span>${treatment.duration || '45 Mins'}</span>
      </div>
    </div>

    <div class="p-5 flex-1 flex flex-col justify-between bg-white">
      <div>
        <div class="font-ui text-[10px] uppercase font-semibold tracking-[0.16em] text-[#9F7A38] mb-1">
          ${treatment.categoryName || 'Medical Aesthetics'}
        </div>
        <h4 class="font-ui text-[15px] font-semibold text-[#1F2428] leading-snug mb-2 group-hover:text-[#163B50] transition-colors cursor-pointer" onclick="openTreatmentModal('${treatment.id}')">
          ${treatment.name}
        </h4>
        <p class="text-[#55595E] text-xs line-clamp-2 mb-4 leading-relaxed">
          ${treatment.shortDesc}
        </p>
      </div>

      <div class="pt-3.5 border-t border-[#F0EDE7] flex items-center justify-between gap-2">
        <div class="flex items-center gap-3">
          <button type="button" onclick="openTreatmentModal('${treatment.id}')" class="font-ui text-[11px] font-semibold text-[#163B50] hover:text-[#9F7A38] inline-flex items-center gap-1 transition-colors">
            <span>Details</span>
            <i data-lucide="arrow-up-right" class="w-3.5 h-3.5"></i>
          </button>
          ${guideUrl ? `<a href="${guideUrl}" class="font-ui text-[11px] font-medium text-[#7E838A] hover:text-[#1F2428] underline underline-offset-4 transition-colors">Full Guide</a>` : ''}
        </div>
        <a href="https://wa.me/94777143626?text=${waMsg}" target="_blank" rel="noopener noreferrer"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#FAFAFA] hover:bg-[#163B50] text-[#163B50] hover:text-white border border-[#EAE7E1] hover:border-[#163B50] font-ui text-[10px] font-semibold uppercase tracking-wider transition-colors"
          title="Inquire via WhatsApp">
          <i data-lucide="message-circle" class="w-3 h-3"></i>
          <span>Inquire</span>
        </a>
      </div>
    </div>
  `;
  return card;
}

function initTreatmentsGrid() {
  const container = document.getElementById('treatments-grid');
  const filterButtons = document.querySelectorAll('.treatment-filter-btn');
  const searchInput = document.getElementById('treatment-search-input');

  if (!container) return;

  let activeFilter = 'all';
  let searchQuery = '';

  const updateFilterCounts = (treatments) => {
    const counts = { all: treatments.length };
    treatments.forEach(t => {
      const k = t.category || 'other';
      counts[k] = (counts[k] || 0) + 1;
    });
    document.querySelectorAll('.filter-count').forEach(el => {
      const k = el.getAttribute('data-count-for');
      el.textContent = counts[k] ? `(${counts[k]})` : '';
    });
  };

  const setActiveTabUI = (filter) => {
    filterButtons.forEach(b => {
      const isMatch = b.getAttribute('data-filter') === filter;
      if (isMatch) {
        b.classList.add('is-active');
        b.classList.remove('bg-white', 'text-[#3C4146]', 'border-[#EAE7E1]');
      } else {
        b.classList.remove('is-active');
        b.classList.add('bg-white', 'text-[#3C4146]', 'border-[#EAE7E1]');
      }
    });
  };

  const renderCards = (filter = activeFilter, query = searchQuery) => {
    activeFilter = filter;
    searchQuery = (query || '').trim().toLowerCase();
    const treatments = getLiveTreatmentsList();
    updateFilterCounts(treatments);
    setActiveTabUI(activeFilter);

    container.innerHTML = '';

    let filtered = activeFilter === 'all'
      ? treatments
      : treatments.filter(t => t.category === activeFilter);

    if (searchQuery) {
      filtered = filtered.filter(t =>
        (t.name || '').toLowerCase().includes(searchQuery) ||
        (t.shortDesc || '').toLowerCase().includes(searchQuery) ||
        (t.categoryName || '').toLowerCase().includes(searchQuery) ||
        (t.suitableFor || '').toLowerCase().includes(searchQuery) ||
        (t.tag || '').toLowerCase().includes(searchQuery)
      );
    }

    if (filtered.length === 0) {
      container.innerHTML = `
        <div class="text-center py-14 px-6 bg-[#FAFAFA] rounded-2xl border border-[#EAE7E1]">
          <p class="font-ui text-sm font-semibold text-[#1F2428]">No treatments matched "${searchQuery}"</p>
          <p class="text-xs text-[#7E838A] mt-1">Try searching for HydraFacial, Acne, Laser, PRP, GFC, Melasma, or Botox.</p>
          <button type="button" id="reset-treatment-search-btn" class="mt-4 btn-luxury-outline px-5 py-2">Show All Treatments</button>
        </div>
      `;
      const resetBtn = document.getElementById('reset-treatment-search-btn');
      if (resetBtn) {
        resetBtn.addEventListener('click', () => {
          if (searchInput) searchInput.value = '';
          renderCards('all', '');
        });
      }
      initLucide();
      return;
    }

    // Grouped view by category when viewing 'All Categories' without search
    if (activeFilter === 'all' && !searchQuery) {
      const groupedKeys = new Set();
      TREATMENT_CATEGORIES_META.forEach(cat => {
        const items = filtered.filter(t => t.category === cat.key);
        if (items.length === 0) return;
        groupedKeys.add(cat.key);

        const sectionEl = document.createElement('div');
        sectionEl.className = 'treatment-category-group';
        sectionEl.innerHTML = `
          <div class="category-group-header">
            <div>
              <span class="font-ui text-[10px] uppercase tracking-[0.2em] text-[#9F7A38] font-semibold">${cat.num} · Clinical Category</span>
              <h3 class="font-serif text-2xl sm:text-3xl font-medium text-[#1F2428] mt-0.5">${cat.title}</h3>
              <p class="text-xs text-[#7E838A] mt-1">${cat.subtitle}</p>
            </div>
            <button type="button" onclick="selectTreatmentCategory('${cat.key}')" class="font-ui text-[11px] font-semibold text-[#163B50] hover:text-[#9F7A38] transition-colors shrink-0">
              ${items.length} ${items.length === 1 ? 'Protocol' : 'Protocols'} →
            </button>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 category-cards-slot"></div>
        `;
        const slot = sectionEl.querySelector('.category-cards-slot');
        items.forEach((t, idx) => slot.appendChild(buildTreatmentCard(t, idx)));
        container.appendChild(sectionEl);
      });

      // Render any custom categories added from Admin Portal
      const extraItems = filtered.filter(t => !groupedKeys.has(t.category));
      if (extraItems.length > 0) {
        const extraSection = document.createElement('div');
        extraSection.className = 'treatment-category-group';
        extraSection.innerHTML = `
          <div class="category-group-header">
            <div>
              <span class="font-ui text-[10px] uppercase tracking-[0.2em] text-[#9F7A38] font-semibold">Additional Protocols</span>
              <h3 class="font-serif text-2xl sm:text-3xl font-medium text-[#1F2428] mt-0.5">Specialized Aesthetics</h3>
            </div>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 category-cards-slot"></div>
        `;
        const slot = extraSection.querySelector('.category-cards-slot');
        extraItems.forEach((t, idx) => slot.appendChild(buildTreatmentCard(t, idx)));
        container.appendChild(extraSection);
      }
    } else {
      // Flat filtered grid for a specific category or search query
      const meta = TREATMENT_CATEGORIES_META.find(c => c.key === activeFilter);
      if (meta && !searchQuery) {
        const hdr = document.createElement('div');
        hdr.className = 'category-group-header';
        hdr.innerHTML = `
          <div>
            <span class="font-ui text-[10px] uppercase tracking-[0.2em] text-[#9F7A38] font-semibold">${meta.num} · Selected Category</span>
            <h3 class="font-serif text-2xl sm:text-3xl font-medium text-[#1F2428] mt-0.5">${meta.title}</h3>
            <p class="text-xs text-[#7E838A] mt-1">${meta.subtitle}</p>
          </div>
          <button type="button" onclick="selectTreatmentCategory('all')" class="font-ui text-[11px] font-semibold text-[#163B50] hover:text-[#9F7A38] transition-colors shrink-0">
            ← View All Categories
          </button>
        `;
        container.appendChild(hdr);
      }

      const grid = document.createElement('div');
      grid.className = 'grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6';
      filtered.forEach((t, idx) => grid.appendChild(buildTreatmentCard(t, idx)));
      container.appendChild(grid);
    }

    initLucide();
  };

  // Expose category selection helpers for Header Dropdown & Concern Cards
  window.selectTreatmentCategory = (category) => {
    if (searchInput) searchInput.value = '';
    renderCards(category || 'all', '');
  };

  window.jumpToTreatmentCategory = (category) => {
    window.selectTreatmentCategory(category);
    const sec = document.getElementById('treatments');
    if (sec) sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
  };

  // Initial render
  renderCards('all', '');

  // Fetch latest live server-saved treatments so Admin Portal updates show for EVERY visitor immediately
  fetch('backend/treatments_api.php', { cache: 'no-store' })
    .then(r => r.ok ? r.json() : null)
    .then(data => {
      if (data && data.status === 'success' && Array.isArray(data.treatments) && data.treatments.length > 0) {
        liveTreatmentsCache = data.treatments;
        try { if (typeof saveStoredTreatments === 'function') saveStoredTreatments(data.treatments); } catch (e) {}
        renderCards(activeFilter, searchQuery);
      }
    })
    .catch(() => {});

  // Filter button clicks
  filterButtons.forEach(btn => {
    btn.addEventListener('click', () => {
      const category = btn.getAttribute('data-filter');
      renderCards(category, searchInput ? searchInput.value : '');
    });
  });

  // Live search input
  if (searchInput) {
    searchInput.addEventListener('input', (e) => {
      renderCards(activeFilter, e.target.value);
    });
  }
}

/* -------------------------------------------------------------------------- */
/* 4. Featured Skincare Products Spotlight                                   */
/* -------------------------------------------------------------------------- */
function initHomeFeaturedProducts() {
  const container = document.getElementById('home-featured-products');
  if (!container) return;

  const products = typeof getStoredProducts === 'function' ? getStoredProducts() : DEFAULT_PRODUCTS_DATA;
  const featured = products.slice(0, 3);

  container.innerHTML = '';
  featured.forEach((product, index) => {
    const card = document.createElement('div');
    card.className = 'product-card';
    card.setAttribute('data-aos', 'fade-up');
    card.setAttribute('data-aos-delay', `${index * 100}`);

    card.innerHTML = `
      <div class="product-img-wrap">
        <img src="${product.image}" alt="${product.name}" loading="lazy" onerror="this.onerror=null; this.src='Photos/treatments/all treatments.jpg'">
        <div class="absolute top-3.5 left-3.5">
          <span class="text-[10px] uppercase font-bold px-2.5 py-1 rounded-full bg-white/95 text-gold-700 border border-gold-400/30 shadow-sm">
            ${product.tag}
          </span>
        </div>
      </div>

      <div class="p-5 flex-1 flex flex-col justify-between">
        <div>
          <div class="text-[11px] uppercase tracking-wider text-gold-600 font-semibold mb-1">
            ${product.categoryName}
          </div>
          <h3 class="font-serif text-lg font-bold text-slate-900 mb-2 hover:text-gold-700 transition-colors line-clamp-1">
            ${product.name}
          </h3>
          <p class="text-xs text-slate-600 line-clamp-2 mb-3 font-light">
            ${product.shortDesc}
          </p>
        </div>

        <div class="pt-3 border-t border-gold-400/20 flex items-center justify-between">
          <div>
            <span class="text-xs text-slate-500 block">Price</span>
            <span class="font-serif font-bold text-slate-900 text-base">${product.priceFormatted}</span>
          </div>
          <a href="products.html" class="btn-luxury-gold px-4 py-2 text-xs flex items-center gap-1.5">
            <span>Shop Now</span>
            <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
          </a>
        </div>
      </div>
    `;
    container.appendChild(card);
  });

  initLucide();
}

/* -------------------------------------------------------------------------- */
/* 5. Treatment Detail Modal                                                 */
/* -------------------------------------------------------------------------- */
function initTreatmentModal() {
  const modal = document.getElementById('treatment-modal');
  const closeBtn = document.getElementById('close-treatment-modal');

  if (!modal) return;

  const closeModal = () => {
    modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
  };

  if (closeBtn) closeBtn.addEventListener('click', closeModal);
  modal.addEventListener('click', (e) => {
    if (e.target === modal) closeModal();
  });

  window.openTreatmentModal = (id) => {
    const treatments = getLiveTreatmentsList();
    const treatment = treatments.find(t => t.id === id);
    if (!treatment) return;

    document.getElementById('modal-t-img').src = treatment.image;
    document.getElementById('modal-t-img').onerror = function() { this.src = 'Photos/treatments/all treatments.jpg'; };
    document.getElementById('modal-t-tag').textContent = treatment.tag || 'Clinical Standard';
    document.getElementById('modal-t-category').textContent = treatment.categoryName || 'Medical Cosmetology';
    document.getElementById('modal-t-name').textContent = treatment.name;
    document.getElementById('modal-t-desc').textContent = treatment.fullDesc || treatment.shortDesc;
    document.getElementById('modal-t-duration').textContent = treatment.duration || '45 Mins';
    document.getElementById('modal-t-downtime').textContent = treatment.downtime || 'Zero Downtime';
    document.getElementById('modal-t-doctor').textContent = treatment.doctor || 'Dr. Indi';

    // Render benefits list
    const benefitsList = document.getElementById('modal-t-benefits');
    benefitsList.innerHTML = '';
    const benefits = treatment.benefits || [
      "Physician-supervised clinical precision",
      "FDA-cleared medical grade technology",
      "Immediate visible cellular skin enhancement"
    ];

    benefits.forEach(b => {
      const li = document.createElement('li');
      li.className = 'flex items-start gap-2 text-sm text-slate-700';
      li.innerHTML = `
        <i data-lucide="check-circle-2" class="w-4 h-4 text-gold-600 shrink-0 mt-0.5"></i>
        <span>${b}</span>
      `;
      benefitsList.appendChild(li);
    });

    const waBtn = document.getElementById('modal-t-wa-btn');
    if (waBtn) {
      const msg = `Hi Sapphire Luxury Aesthetics, I would like to inquire about "${treatment.name}" with Dr. Indi.`;
      waBtn.href = `https://wa.me/94777143626?text=${encodeURIComponent(msg)}`;
    }

    const bookBtn = document.getElementById('modal-t-book-btn');
    if (bookBtn) {
      bookBtn.onclick = () => {
        closeModal();
        openBookingWithTreatment(treatment.id);
      };
    }

    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
    initLucide();
  };
}

/* -------------------------------------------------------------------------- */
/* 6. Virtual Skin & Hair Advisor Quiz                                       */
/* -------------------------------------------------------------------------- */
function initSkinAdvisorQuiz() {
  const concernBtns = document.querySelectorAll('.quiz-concern-btn');
  const typeBtns = document.querySelectorAll('.quiz-type-btn');
  const restartBtn = document.getElementById('quiz-restart-btn');

  let selectedConcern = null;
  let selectedType = null;

  const concernProtocols = {
    acne: {
      title: "Clinical Acne Clearance & Pore Refinement Protocol",
      doctorRec: "Dr. Indi's Targeted Acne Eradication Pathway",
      treatments: ["Doctor-Led Clinical Acne & Scar Revision", "Hollywood Carbon Laser Peel", "Medical HydraFacial"],
      benefits: "Controls active inflammatory outbreaks, unblocks clogged follicles, and reduces red/brown post-acne marks.",
      ctaTreatmentId: "clinical-acne-scar"
    },
    hair: {
      title: "Medical PRP & Follicular Density Restoration",
      doctorRec: "Advanced Autologous Scalp Revival Protocol",
      treatments: ["Medical PRP Hair Follicle Regeneration", "Scalp Detox & Micro-Nutrient Meso Infusion"],
      benefits: "Halts progressive hair thinning, reactivates dormant miniaturized follicles, and fortifies hair shaft thickness.",
      ctaTreatmentId: "prp-hair-restoration"
    },
    pigmentation: {
      title: "Depigmentation & Melasma Restoration Protocol",
      doctorRec: "Medical Brightening & Melanin Inhibition Therapy",
      treatments: ["Targeted Melasma & Pigmentation Correction", "Medical HydraFacial Deluxe", "Laser Toning"],
      benefits: "Fades stubborn dark patches safely without rebound hyperpigmentation under tropical sun conditions.",
      ctaTreatmentId: "melasma-pigmentation-therapy"
    },
    aging: {
      title: "Cellular Bio-Revitalization & Anti-Wrinkle Pathway",
      doctorRec: "Dr. Indi's Bespoke Facial Harmonization & Youth Protocol",
      treatments: ["Vampire Facial (PRP Bio-Revitalization)", "Profhilo® Hyaluronic Remodeling", "Bespoke Dermal Fillers"],
      benefits: "Restores facial elasticity, smoothens dynamic expression lines, and elevates skin firmness naturally.",
      ctaTreatmentId: "vampire-facial-prp"
    },
    glow: {
      title: "Red-Carpet Porcelain Glow & Instant Hydration",
      doctorRec: "Sapphire Signature Radiance Protocol",
      treatments: ["Medical HydraFacial Deluxe", "Hollywood Carbon Laser Peel", "Sapphire Royal IV Glow"],
      benefits: "Instantly revives dull, fatigued skin, deep cleanses pores, and delivers lasting luminous glass-skin glow.",
      ctaTreatmentId: "hydrafacial-deluxe"
    }
  };

  concernBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      selectedConcern = btn.getAttribute('data-concern');
      document.getElementById('quiz-step-1').classList.add('hidden');
      document.getElementById('quiz-step-2').classList.remove('hidden');
    });
  });

  typeBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      selectedType = btn.getAttribute('data-type');
      showResult();
    });
  });

  const showResult = () => {
    document.getElementById('quiz-step-2').classList.add('hidden');
    document.getElementById('quiz-step-3').classList.remove('hidden');

    const protocol = concernProtocols[selectedConcern] || concernProtocols.glow;

    document.getElementById('quiz-protocol-title').textContent = protocol.title;
    document.getElementById('quiz-protocol-doctor').textContent = protocol.doctorRec;
    document.getElementById('quiz-protocol-benefits').textContent = protocol.benefits;

    const list = document.getElementById('quiz-protocol-treatments');
    list.innerHTML = '';
    protocol.treatments.forEach(t => {
      const li = document.createElement('li');
      li.className = 'flex items-center gap-2 text-sm text-slate-800 font-medium';
      li.innerHTML = `
        <i data-lucide="sparkles" class="w-4 h-4 text-gold-600 shrink-0"></i>
        <span>${t}</span>
      `;
      list.appendChild(li);
    });

    const quizWaBtn = document.getElementById('quiz-wa-btn');
    if (quizWaBtn) {
      const msg = `Hi Dr. Indi, I completed the Virtual Skin Advisor (Concern: ${selectedConcern}, Skin Type: ${selectedType}) and received the "${protocol.title}" recommendation. I would like to schedule a consultation.`;
      quizWaBtn.href = `https://wa.me/94777143626?text=${encodeURIComponent(msg)}`;
    }

    const bookBtn = document.getElementById('quiz-book-btn');
    if (bookBtn) {
      bookBtn.onclick = () => {
        openBookingWithTreatment(protocol.ctaTreatmentId);
      };
    }

    initLucide();
  };

  if (restartBtn) {
    restartBtn.addEventListener('click', () => {
      selectedConcern = null;
      selectedType = null;
      document.getElementById('quiz-step-3').classList.add('hidden');
      document.getElementById('quiz-step-1').classList.remove('hidden');
    });
  }
}

/* -------------------------------------------------------------------------- */
/* 7. Multi-Step Appointment Booking System                                 */
/* -------------------------------------------------------------------------- */
function initBookingModal() {
  const modal = document.getElementById('booking-modal');
  const closeBtn = document.getElementById('close-booking-modal');
  const bookingForm = document.getElementById('booking-form');
  const openButtons = document.querySelectorAll('.open-booking-trigger');

  let currentStep = 1;
  const totalSteps = 3;

  // Pre-fill treatment dropdown from treatments database
  const treatmentSelect = document.getElementById('booking-treatment');
  if (treatmentSelect) {
    treatmentSelect.innerHTML = '<option value="" disabled selected>Select Desired Medical Treatment</option>';
    const treatments = typeof getStoredTreatments === 'function' ? getStoredTreatments() : TREATMENTS_DATA;
    treatments.forEach(t => {
      const opt = document.createElement('option');
      opt.value = t.name;
      opt.setAttribute('data-id', t.id);
      opt.textContent = `${t.name} (${t.categoryName || 'Medical'})`;
      treatmentSelect.appendChild(opt);
    });
  }

  // Set min date to today
  const dateInput = document.getElementById('booking-date');
  if (dateInput) {
    const today = new Date().toISOString().split('T')[0];
    dateInput.min = today;
    dateInput.value = today;
  }

  const showStep = (step) => {
    for (let i = 1; i <= totalSteps; i++) {
      const stepEl = document.getElementById(`booking-step-${i}`);
      if (stepEl) {
        if (i === step) {
          stepEl.classList.remove('hidden');
        } else {
          stepEl.classList.add('hidden');
        }
      }
    }
    currentStep = step;
  };

  const openModal = () => {
    if (!ONLINE_BOOKING_ENABLED) return;
    showStep(1);
    document.getElementById('booking-success-view').classList.add('hidden');
    document.getElementById('booking-wizard-view').classList.remove('hidden');
    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
    initLucide();
  };

  const closeModal = () => {
    modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
  };

  if (ONLINE_BOOKING_ENABLED) {
    openButtons.forEach(btn => btn.addEventListener('click', openModal));
  }
  if (closeBtn) closeBtn.addEventListener('click', closeModal);
  modal.addEventListener('click', (e) => {
    if (e.target === modal) closeModal();
  });

  window.openBookingWithTreatment = (treatmentId) => {
    if (!ONLINE_BOOKING_ENABLED) return;
    openModal();
    if (treatmentSelect) {
      const treatments = typeof getStoredTreatments === 'function' ? getStoredTreatments() : TREATMENTS_DATA;
      const found = treatments.find(t => t.id === treatmentId);
      if (found) {
        treatmentSelect.value = found.name;
      }
    }
  };

  // Step Navigation Buttons
  const nextBtn1 = document.getElementById('step-1-next');
  const prevBtn2 = document.getElementById('step-2-prev');
  const nextBtn2 = document.getElementById('step-2-next');
  const prevBtn3 = document.getElementById('step-3-prev');

  if (nextBtn1) {
    nextBtn1.addEventListener('click', () => {
      const treatment = document.getElementById('booking-treatment').value;
      if (!treatment) {
        alert('Please select a treatment first.');
        return;
      }
      showStep(2);
    });
  }

  if (prevBtn2) {
    prevBtn2.addEventListener('click', () => showStep(1));
  }

  if (nextBtn2) {
    nextBtn2.addEventListener('click', () => {
      const date = document.getElementById('booking-date').value;
      const time = document.getElementById('booking-time').value;
      if (!date || !time) {
        alert('Please pick a preferred date and time slot.');
        return;
      }
      showStep(3);
    });
  }

  if (prevBtn3) {
    prevBtn3.addEventListener('click', () => showStep(2));
  }

  // Handle final submission
  if (bookingForm) {
    bookingForm.addEventListener('submit', async (e) => {
      e.preventDefault();

      const treatment = document.getElementById('booking-treatment').value;
      const doctor = document.getElementById('booking-doctor').value;
      const date = document.getElementById('booking-date').value;
      const time = document.getElementById('booking-time').value;
      const name = document.getElementById('booking-name').value.trim();
      const phone = document.getElementById('booking-phone').value.trim();
      const email = document.getElementById('booking-email').value.trim();
      const notes = document.getElementById('booking-notes').value.trim();

      if (!name || !phone) {
        alert('Please provide your name and contact phone number.');
        return;
      }

      const submitBtn = document.getElementById('booking-submit-btn');
      const originalText = submitBtn.innerHTML;
      submitBtn.innerHTML = `
        <i data-lucide="loader-2" class="w-4 h-4 animate-spin inline mr-1"></i>
        <span>Confirming...</span>
      `;
      submitBtn.disabled = true;

      const bookingRef = "SLA-" + Math.floor(100000 + Math.random() * 900000);

      const bookingPayload = {
        id: bookingRef,
        name,
        phone,
        email,
        treatment,
        doctor,
        date,
        time,
        notes,
        status: "Pending",
        createdAt: new Date().toISOString()
      };

      // Store in localStorage bookings queue for the Admin Dashboard
      try {
        const storedBookings = JSON.parse(localStorage.getItem('sapphire_bookings_log') || '[]');
        storedBookings.unshift(bookingPayload);
        localStorage.setItem('sapphire_bookings_log', JSON.stringify(storedBookings));
      } catch (err) {
        console.error("Failed to log booking in localStorage", err);
      }

      // Generate pre-filled WhatsApp link
      const waMessage = `*Sapphire Luxury Aesthetics Appointment Request*%0A` +
        `Ref ID: ${bookingRef}%0A` +
        `Client: ${encodeURIComponent(name)}%0A` +
        `Phone: ${encodeURIComponent(phone)}%0A` +
        `Treatment: ${encodeURIComponent(treatment)}%0A` +
        `Doctor: ${encodeURIComponent(doctor)}%0A` +
        `Date: ${encodeURIComponent(date)}%0A` +
        `Time: ${encodeURIComponent(time)}%0A` +
        (notes ? `Notes: ${encodeURIComponent(notes)}%0A` : '') +
        `%0APlease confirm my consultation slot. Thank you!`;

      const waUrl = `https://wa.me/94777143626?text=${waMessage}`;

      // Update success view
      document.getElementById('success-client-name').textContent = name;
      document.getElementById('success-booking-ref').textContent = bookingRef;
      document.getElementById('success-treatment').textContent = treatment;
      document.getElementById('success-datetime').textContent = `${date} at ${time}`;
      document.getElementById('success-doctor').textContent = doctor;

      const waDirectBtn = document.getElementById('success-wa-direct-btn');
      if (waDirectBtn) {
        waDirectBtn.href = waUrl;
      }

      // Trigger Confetti
      if (window.confetti) {
        window.confetti({
          particleCount: 80,
          spread: 70,
          origin: { y: 0.6 },
          colors: ['#D4AF37', '#C5A880', '#0C1A30', '#FDFBF7']
        });
      }

      submitBtn.innerHTML = originalText;
      submitBtn.disabled = false;

      // Show success screen
      document.getElementById('booking-wizard-view').classList.add('hidden');
      document.getElementById('booking-success-view').classList.remove('hidden');
      initLucide();
    });
  }
}

/* -------------------------------------------------------------------------- */
/* 8. Interactive Before & After Slider                                      */
/* -------------------------------------------------------------------------- */
function initComparisonSlider() {
  const container = document.getElementById('before-after-slider');
  if (!container) return;

  const afterImg = container.querySelector('.comparison-image-after');
  const handle = container.querySelector('.comparison-slider-handle');

  if (!afterImg || !handle) return;

  let isDragging = false;

  const updateSlider = (clientX) => {
    const rect = container.getBoundingClientRect();
    let x = clientX - rect.left;
    if (x < 0) x = 0;
    if (x > rect.width) x = rect.width;

    const percentage = (x / rect.width) * 100;
    afterImg.style.clipPath = `polygon(0 0, ${percentage}% 0, ${percentage}% 100%, 0 100%)`;
    handle.style.left = `${percentage}%`;
  };

  container.addEventListener('mousedown', (e) => {
    isDragging = true;
    updateSlider(e.clientX);
  });

  window.addEventListener('mouseup', () => {
    isDragging = false;
  });

  window.addEventListener('mousemove', (e) => {
    if (!isDragging) return;
    updateSlider(e.clientX);
  });

  // Touch support for mobile
  container.addEventListener('touchstart', (e) => {
    isDragging = true;
    updateSlider(e.touches[0].clientX);
  });

  window.addEventListener('touchend', () => {
    isDragging = false;
  });

  window.addEventListener('touchmove', (e) => {
    if (!isDragging) return;
    updateSlider(e.touches[0].clientX);
  });
}

/* -------------------------------------------------------------------------- */
/* 9. Testimonials Swiper Slider (Synced with Reviews Database)              */
/* -------------------------------------------------------------------------- */
function initTestimonialsSlider() {
  const wrapper = document.getElementById('reviews-slider-wrapper');
  if (!wrapper) return;

  const reviews = typeof getStoredReviews === 'function' ? getStoredReviews() : DEFAULT_REVIEWS_DATA;

  wrapper.innerHTML = '';
  reviews.forEach(review => {
    const slide = document.createElement('div');
    slide.className = 'swiper-slide';

    const initials = (review.clientName || 'VIP')
      .split(' ')
      .filter(Boolean)
      .map(n => n[0])
      .join('')
      .substring(0, 2)
      .toUpperCase();

    slide.innerHTML = `
      <div class="clinical-card rounded-2xl p-6 flex flex-col justify-between h-full space-y-4">
        <div>
          <!-- Star Rating -->
          <div class="flex items-center gap-1 text-[#C49A52] mb-3">
            ${Array(review.rating || 5).fill('<i data-lucide="star" class="w-3.5 h-3.5 fill-[#C49A52] text-[#C49A52]"></i>').join('')}
          </div>

          <p class="text-[#3C4146] text-sm leading-relaxed">
            "${review.quote}"
          </p>
        </div>

        <div class="pt-4 border-t border-[#F0EDE7] flex items-center justify-between gap-2">
          <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-full bg-[#FAFAFA] border border-[#EAE7E1] flex items-center justify-center font-ui font-semibold text-xs text-[#163B50] shrink-0">
              ${initials}
            </div>
            <div>
              <h4 class="font-ui font-semibold text-[#1F2428] text-xs">${review.clientName}</h4>
              <span class="text-[11px] text-[#9F7A38] font-medium block">${review.treatment}</span>
            </div>
          </div>
          <span class="font-ui text-[10px] text-emerald-700 font-semibold bg-emerald-50 px-2.5 py-0.5 rounded-full border border-emerald-200 flex items-center gap-1 shrink-0">
            <i data-lucide="check" class="w-3 h-3"></i>
            <span>Verified</span>
          </span>
        </div>
      </div>
    `;
    wrapper.appendChild(slide);
  });

  if (typeof Swiper !== 'undefined') {
    new Swiper('.testimonials-swiper', {
      slidesPerView: 1,
      spaceBetween: 24,
      loop: true,
      autoplay: {
        delay: 5000,
        disableOnInteraction: false,
      },
      pagination: {
        el: '.swiper-pagination',
        clickable: true,
      },
      navigation: {
        nextEl: '.swiper-button-next',
        prevEl: '.swiper-button-prev',
      },
      breakpoints: {
        768: {
          slidesPerView: 2,
          spaceBetween: 30,
        },
        1024: {
          slidesPerView: 3,
          spaceBetween: 30,
        }
      }
    });
  }
}

/* -------------------------------------------------------------------------- */
/* 10. FAQ Accordion                                                         */
/* -------------------------------------------------------------------------- */
function initFaqAccordion() {
  const faqItems = document.querySelectorAll('.faq-item');

  faqItems.forEach(item => {
    const header = item.querySelector('.faq-header');
    const content = item.querySelector('.faq-content');
    const icon = item.querySelector('.faq-icon');

    if (header && content) {
      header.addEventListener('click', () => {
        const isOpen = !content.classList.contains('hidden');

        // Close other items
        faqItems.forEach(otherItem => {
          const otherContent = otherItem.querySelector('.faq-content');
          const otherIcon = otherItem.querySelector('.faq-icon');
          if (otherContent && otherContent !== content) {
            otherContent.classList.add('hidden');
            if (otherIcon) otherIcon.style.transform = 'rotate(0deg)';
          }
        });

        if (isOpen) {
          content.classList.add('hidden');
          if (icon) icon.style.transform = 'rotate(0deg)';
        } else {
          content.classList.remove('hidden');
          if (icon) icon.style.transform = 'rotate(180deg)';
        }
      });
    }
  });
}

/* -------------------------------------------------------------------------- */
/* 11. Contact & Inquiry Form                                                */
/* -------------------------------------------------------------------------- */
function initContactForm() {
  const form = document.getElementById('contact-form');
  if (!form) return;

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const name = form.name.value.trim();
    const phone = form.phone.value.trim();
    const treatment = form.treatment.value;
    const message = form.message.value.trim();

    const waMsg = `*Sapphire Luxury Aesthetics Inquiry*%0A` +
      `Name: ${encodeURIComponent(name)}%0A` +
      `Phone: ${encodeURIComponent(phone)}%0A` +
      `Treatment: ${encodeURIComponent(treatment)}%0A` +
      (message ? `Message: ${encodeURIComponent(message)}%0A` : '') +
      `%0APlease provide further details.`;

    window.open(`https://wa.me/94777143626?text=${waMsg}`, '_blank');
    alert('Thank you! Redirecting to WhatsApp Concierge for instant response.');
    form.reset();
  });
}

/* -------------------------------------------------------------------------- */
/* 12. Clinical Stories & Dynamic Video Reel Player                           */
/* -------------------------------------------------------------------------- */
let activeReelData = null;

let liveReelsCache = null;

function renderClinicReelsGrid(reels) {
  const container = document.getElementById('clinic-reels-grid');
  if (!container || !reels || reels.length === 0) return;

  liveReelsCache = reels;
  container.innerHTML = '';

  reels.forEach((reel, index) => {
    const isHero = index === 0;
    const card = document.createElement('div');
    card.className = 'story-reel-card group cursor-pointer';
    card.onclick = () => openStoryReel(reel.id);

    if (isHero) {
      card.innerHTML = `
        <div class="story-progress-container">
          <div class="story-progress-segment active"></div>
          <div class="story-progress-segment"></div>
        </div>

        <video id="clinic-main-video" src="${reel.videoUrl}" autoplay loop muted playsinline preload="auto" poster="${reel.poster || 'Photos/Logo.jpg'}" class="w-full h-full object-cover"></video>

        <div class="story-gradient-overlay"></div>

        <div class="absolute top-7 left-3 right-3 z-20 flex justify-between items-center gap-1.5">
          <div class="flex items-center gap-1.5 bg-slate-900/80 backdrop-blur-md px-2.5 py-1 rounded-full border border-gold-400/35 text-white text-[9px] font-bold uppercase tracking-wider">
            <span class="w-1.5 h-1.5 rounded-full bg-red-500 animate-ping"></span>
            <span>${reel.tag || 'LIVE REEL'}</span>
          </div>
          <button type="button" id="video-mute-btn" onclick="event.stopPropagation(); toggleVideoMute(event);" title="Mute / Unmute"
            class="w-7 h-7 rounded-full bg-black/65 text-white flex items-center justify-center backdrop-blur-md border border-white/20 hover:scale-110 transition-transform shrink-0">
            <i data-lucide="volume-x" class="w-3.5 h-3.5"></i>
          </button>
        </div>

        <div class="absolute inset-0 z-10 flex items-center justify-center pointer-events-none opacity-0 group-hover:opacity-100 transition-opacity">
          <div class="w-12 h-12 rounded-full bg-black/60 border border-gold-400/80 text-gold-300 flex items-center justify-center backdrop-blur-sm shadow-xl">
            <i data-lucide="maximize-2" class="w-5 h-5"></i>
          </div>
        </div>

        <div class="absolute bottom-3 left-3 right-3 z-20 space-y-0.5 text-white">
          <span class="text-[9px] uppercase font-bold tracking-widest text-gold-300 block">Tap for Full HD</span>
          <h4 class="font-serif text-sm font-bold leading-snug line-clamp-2">
            ${reel.title}
          </h4>
          <p class="text-[10px] text-slate-200 line-clamp-1 font-light">
            ${reel.description}
          </p>
        </div>
      `;
    } else {
      card.innerHTML = `
        <div class="story-progress-container">
          <div class="story-progress-segment active"></div>
          <div class="story-progress-segment"></div>
        </div>

        <img src="${reel.poster || 'Photos/Logo.jpg'}" alt="${reel.title}" loading="lazy" decoding="async" class="w-full h-full object-cover">

        <div class="story-gradient-overlay"></div>

        <div class="absolute inset-0 z-10 flex items-center justify-center pointer-events-none">
          <div class="w-12 h-12 rounded-full bg-black/55 border border-gold-400/70 text-gold-300 flex items-center justify-center backdrop-blur-sm group-hover:scale-110 group-hover:bg-gold-500 group-hover:text-sapphire-950 transition-all shadow-lg">
            <i data-lucide="play" class="w-5 h-5 fill-current ml-0.5"></i>
          </div>
        </div>

        <div class="absolute top-7 left-3 z-20">
          <span class="text-[9px] uppercase font-bold px-2.5 py-0.5 rounded-full bg-black/70 text-gold-300 border border-gold-400/35 backdrop-blur-sm">
            ${reel.category || 'Clinical Story'}
          </span>
        </div>

        <div class="absolute bottom-3 left-3 right-3 z-20 space-y-0.5 text-white">
          <h5 class="font-serif text-sm font-bold leading-snug line-clamp-2">${reel.title}</h5>
          <p class="text-[10px] text-slate-300 line-clamp-1">${reel.description}</p>
        </div>
      `;
    }

    container.appendChild(card);
  });

  initLucide();

  // Safely ensure inline preview video starts playing muted immediately & whenever scrolled into view
  const inlineVid = document.getElementById('clinic-main-video');
  if (inlineVid) {
    inlineVid.muted = true;
    inlineVid.defaultMuted = true;
    inlineVid.setAttribute('muted', '');
    inlineVid.setAttribute('playsinline', '');
    const tryPlayInline = () => {
      if (inlineVid.paused) {
        inlineVid.play().catch(() => {});
      }
    };
    inlineVid.addEventListener('canplay', tryPlayInline, { once: true });
    inlineVid.addEventListener('error', () => {
      if (inlineVid.src && !inlineVid.src.endsWith('Video/clinic-reel.mp4')) {
        inlineVid.src = 'Video/clinic-reel.mp4';
        inlineVid.load();
      }
    });
    tryPlayInline();

    if ('IntersectionObserver' in window) {
      const obs = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
          const modalOpen = !document.getElementById('reel-video-modal')?.classList.contains('hidden');
          if (entry.isIntersecting && !modalOpen) {
            inlineVid.play().catch(() => {});
          } else if (!entry.isIntersecting && !inlineVid.paused) {
            inlineVid.pause();
          }
        });
      }, { threshold: 0.2 });
      obs.observe(inlineVid);
    }
  }
}

function initClinicStories() {
  const container = document.getElementById('clinic-reels-grid');
  if (!container) return;

  const fallbackReels = typeof getStoredReels === 'function' ? getStoredReels() : (typeof DEFAULT_REELS_DATA !== 'undefined' ? DEFAULT_REELS_DATA : []);
  renderClinicReelsGrid(fallbackReels);

  // Fetch live server-published reels so every visitor sees newly uploaded MP4 reels
  fetch('backend/reels_api.php', { cache: 'no-store' })
    .then(r => r.ok ? r.json() : null)
    .then(data => {
      if (data && data.status === 'success' && Array.isArray(data.reels) && data.reels.length > 0) {
        renderClinicReelsGrid(data.reels);
      }
    })
    .catch(() => {});

  // Wire live playback progress bar, loading spinner & keyboard controls for the modal player once
  const modalVid = document.getElementById('modal-reel-video-player');
  if (modalVid && !modalVid.dataset.wired) {
    modalVid.dataset.wired = '1';
    const setSpinner = (show) => {
      const sp = document.getElementById('modal-reel-loading');
      if (sp) sp.classList.toggle('hidden', !show);
    };
    modalVid.addEventListener('loadstart', () => setSpinner(true));
    modalVid.addEventListener('waiting', () => setSpinner(true));
    modalVid.addEventListener('canplay', () => {
      setSpinner(false);
      const modal = document.getElementById('reel-video-modal');
      if (modal && !modal.classList.contains('hidden') && modalVid.paused) {
        modalVid.play().catch(() => {
          modalVid.muted = true;
          updateModalMuteIcon(true);
          modalVid.play().catch(() => {});
        });
      }
    });
    modalVid.addEventListener('playing', () => {
      setSpinner(false);
      const pauseInd = document.getElementById('modal-reel-pause-indicator');
      if (pauseInd) pauseInd.classList.add('hidden');
    });
    modalVid.addEventListener('pause', () => {
      const pauseInd = document.getElementById('modal-reel-pause-indicator');
      if (pauseInd) pauseInd.classList.remove('hidden');
    });
    modalVid.addEventListener('error', () => {
      setSpinner(false);
      if (modalVid.src && !modalVid.src.endsWith('Video/clinic-reel.mp4')) {
        modalVid.src = 'Video/clinic-reel.mp4';
        modalVid.load();
      }
    });
    modalVid.addEventListener('timeupdate', () => {
      const bar = document.getElementById('modal-reel-progress-bar');
      if (bar && modalVid.duration > 0) {
        bar.style.width = ((modalVid.currentTime / modalVid.duration) * 100).toFixed(1) + '%';
      }
    });
  }

  if (!window._sapphireReelKeysWired) {
    window._sapphireReelKeysWired = true;
    document.addEventListener('keydown', (e) => {
      const modal = document.getElementById('reel-video-modal');
      if (!modal || modal.classList.contains('hidden')) return;
      if (e.key === 'Escape') closeStoryReelModal();
      else if (e.key === 'ArrowRight') nextStoryReel();
      else if (e.key === 'ArrowLeft') prevStoryReel();
      else if (e.key === ' ') { e.preventDefault(); toggleModalReelPlay(); }
    });
  }
}

function getActiveReelsList() {
  return (Array.isArray(liveReelsCache) && liveReelsCache.length > 0)
    ? liveReelsCache
    : (typeof getStoredReels === 'function' ? getStoredReels() : (typeof DEFAULT_REELS_DATA !== 'undefined' ? DEFAULT_REELS_DATA : []));
}

function updateModalMuteIcon(isMuted) {
  const btn = document.getElementById('modal-reel-mute-btn');
  if (!btn) return;
  btn.innerHTML = `<i data-lucide="${isMuted ? 'volume-x' : 'volume-2'}" class="w-4 h-4"></i>`;
  initLucide();
}

function openStoryReel(reelId) {
  const reels = getActiveReelsList();
  const reel = reels.find(r => r.id === reelId) || reels[0];
  if (!reel) return;

  activeReelData = reel;
  const modal = document.getElementById('reel-video-modal');
  const videoPlayer = document.getElementById('modal-reel-video-player');
  const categoryEl = document.getElementById('modal-reel-category');
  const tagEl = document.getElementById('modal-reel-tag');
  const titleEl = document.getElementById('modal-reel-title');
  const descEl = document.getElementById('modal-reel-desc');
  const waBtn = document.getElementById('modal-reel-wa-btn');
  const progressBar = document.getElementById('modal-reel-progress-bar');
  const pauseInd = document.getElementById('modal-reel-pause-indicator');

  // Pause inline preview video so audio never doubles up
  const inlineVid = document.getElementById('clinic-main-video');
  if (inlineVid && !inlineVid.paused) inlineVid.pause();

  if (categoryEl) categoryEl.textContent = reel.category || 'Live Procedure';
  if (tagEl) tagEl.textContent = reel.tag || 'Dr. Indi • Clinical Protocol';
  if (titleEl) titleEl.textContent = reel.title;
  if (descEl) descEl.textContent = reel.description;
  if (progressBar) progressBar.style.width = '0%';
  if (pauseInd) pauseInd.classList.add('hidden');

  if (waBtn) {
    const waMsg = `Hi Sapphire Luxury Aesthetics, I watched the video reel "${reel.title}" and would like to consult Dr. Indi regarding this treatment.`;
    waBtn.href = `https://wa.me/94777143626?text=${encodeURIComponent(waMsg)}`;
  }

  if (modal) {
    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
  }

  if (videoPlayer) {
    videoPlayer.pause();
    videoPlayer.poster = reel.poster || 'Photos/Logo.jpg';
    videoPlayer.src = reel.videoUrl;
    videoPlayer.load();
    videoPlayer.muted = false;
    updateModalMuteIcon(false);

    const playPromise = videoPlayer.play();
    if (playPromise && typeof playPromise.catch === 'function') {
      playPromise.catch(() => {
        videoPlayer.muted = true;
        updateModalMuteIcon(true);
        videoPlayer.play().catch(() => {
          if (pauseInd) pauseInd.classList.remove('hidden');
        });
      });
    }
  }

  initLucide();
}

function nextStoryReel() {
  const reels = getActiveReelsList();
  if (!reels.length || !activeReelData) return;
  const idx = reels.findIndex(r => r.id === activeReelData.id);
  const next = reels[(idx + 1) % reels.length];
  if (next) openStoryReel(next.id);
}

function prevStoryReel() {
  const reels = getActiveReelsList();
  if (!reels.length || !activeReelData) return;
  const idx = reels.findIndex(r => r.id === activeReelData.id);
  const prev = reels[(idx - 1 + reels.length) % reels.length];
  if (prev) openStoryReel(prev.id);
}

function toggleModalReelPlay() {
  const videoPlayer = document.getElementById('modal-reel-video-player');
  if (!videoPlayer) return;
  if (videoPlayer.paused) {
    videoPlayer.play().catch(() => {});
  } else {
    videoPlayer.pause();
  }
}

function closeStoryReelModal() {
  const modal = document.getElementById('reel-video-modal');
  const videoPlayer = document.getElementById('modal-reel-video-player');
  if (videoPlayer) {
    videoPlayer.pause();
    videoPlayer.removeAttribute('src');
    videoPlayer.load();
  }
  if (modal) modal.classList.add('hidden');
  document.body.classList.remove('overflow-hidden');

  const inlineVid = document.getElementById('clinic-main-video');
  if (inlineVid) {
    inlineVid.muted = true;
    inlineVid.play().catch(() => {});
  }
}

function toggleModalReelMute() {
  const videoPlayer = document.getElementById('modal-reel-video-player');
  if (!videoPlayer) return;
  videoPlayer.muted = !videoPlayer.muted;
  updateModalMuteIcon(videoPlayer.muted);
}

function openBookingFromReel() {
  if (!ONLINE_BOOKING_ENABLED) return;
  closeStoryReelModal();
  if (activeReelData && activeReelData.treatmentId) {
    openBookingWithTreatment(activeReelData.treatmentId);
  } else {
    openBookingModal();
  }
}

function toggleStoryVideo(e) {
  if (e && e.stopPropagation) e.stopPropagation();
  const video = document.getElementById('clinic-main-video');
  if (!video) return;

  if (video.paused) {
    video.play().catch(() => {});
  } else {
    video.pause();
  }
}

function toggleVideoMute(e) {
  if (e && e.stopPropagation) e.stopPropagation();
  const video = document.getElementById('clinic-main-video');
  const btn = document.getElementById('video-mute-btn');
  if (!video) return;

  video.muted = !video.muted;
  if (!video.muted) {
    video.play().catch(() => {});
  }
  if (btn) {
    btn.innerHTML = `<i data-lucide="${video.muted ? 'volume-x' : 'volume-2'}" class="w-3.5 h-3.5"></i>`;
    initLucide();
  }
}

// Global window bindings for inline HTML onclick handlers (safe guards prevent ReferenceError)
window.toggleStoryVideo = toggleStoryVideo;
window.toggleVideoMute = toggleVideoMute;
window.openStoryReel = openStoryReel;
window.nextStoryReel = nextStoryReel;
window.prevStoryReel = prevStoryReel;
window.toggleModalReelPlay = toggleModalReelPlay;
window.closeStoryReelModal = closeStoryReelModal;
window.toggleModalReelMute = toggleModalReelMute;
window.openBookingFromReel = openBookingFromReel;
if (typeof openBookingModal === 'function') window.openBookingModal = openBookingModal;
if (typeof openBookingWithTreatment === 'function') window.openBookingWithTreatment = openBookingWithTreatment;
if (typeof openTreatmentModal === 'function') window.openTreatmentModal = openTreatmentModal;
if (typeof closeTreatmentModal === 'function') window.closeTreatmentModal = closeTreatmentModal;
if (typeof openQuizModal === 'function') window.openQuizModal = openQuizModal;
if (typeof closeQuizModal === 'function') window.closeQuizModal = closeQuizModal;


