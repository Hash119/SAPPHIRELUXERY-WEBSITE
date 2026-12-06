/**
 * Sapphire Luxury Aesthetics - Clinical Reels & Video Stories Database
 * Live Clinical Procedure Videos & Treatment Reels | Colombo 05, Sri Lanka
 */

const DEFAULT_REELS_DATA = [
  {
    id: "reel-1",
    title: "Inside Sapphire Luxury Sanctuary & Medical Team",
    category: "CLINICAL VLOG",
    tag: "LIVE CLINIC REEL",
    videoUrl: "Video/sapphire-sanctuary-intro.mp4",
    poster: "Photos/Logo.jpg",
    description: "Step inside Sapphire Luxury Aesthetics in Colombo 05 — physician-led care, sterile clinical suites & luxury lounge.",
    treatmentId: "hydrafacial-deluxe",
    views: "3.2K",
    featured: true
  },
  {
    id: "reel-2",
    title: "PRP & GFC Hair + Skin Glow — Patient Testimonial",
    category: "PRP & GFC",
    tag: "HAPPY CLIENT",
    videoUrl: "Video/prp-gfc-client-testimonial.mp4",
    poster: "Photos/treatments/gfc.jpg",
    description: "Real international client sharing her PRP & GFC hair restoration and radiant skin glow experience with Dr. Indi.",
    treatmentId: "prp-hair-restoration",
    views: "2.6K",
    featured: true
  },
  {
    id: "reel-3",
    title: "Dr. Indi Live Laser Aesthetics & Facial Contouring",
    category: "LASER CLINIC",
    tag: "DR. INDI LIVE",
    videoUrl: "Video/dr-indi-laser-procedure.mp4",
    poster: "Photos/treatments/carbon laser.jpg",
    description: "Watch Dr. Indi perform precision ICE-cooled facial laser contouring and rejuvenation in our sterile clinical suite.",
    treatmentId: "triple-laser-hair-removal",
    views: "2.9K",
    featured: true
  },
  {
    id: "reel-4",
    title: "Excessive Hair Growth & Laser Reduction — Dr. Lakdinee",
    category: "LASER HAIR",
    tag: "DOCTOR GUIDE",
    videoUrl: "Video/laser-hair-reduction-dr-lakdinee.mp4",
    poster: "Photos/treatments/laser hair.jpg",
    description: "Dr. Lakdinee Samarasekera explains why medical multi-wavelength laser safely eliminates stubborn hair & strawberry skin.",
    treatmentId: "triple-laser-hair-removal",
    views: "3.4K",
    featured: true
  },
  {
    id: "reel-5",
    title: "Smile Line Dermal Fillers — Immediate Before & After",
    category: "DERMAL FILLERS",
    tag: "INSTANT RESULT",
    videoUrl: "Video/smile-line-fillers-before-after.mp4",
    poster: "Photos/treatments/683529831_122213803238360851_45627903908010276_n.jpg",
    description: "Live nasolabial smile line filler procedure with Dr. Karan showing natural, instant softening with zero downtime.",
    treatmentId: "anti-wrinkle-botox-fillers",
    views: "4.1K",
    featured: true
  }
];

const REELS_DATA_VERSION = '20261207-5videos';

function getStoredReels() {
  const savedVersion = localStorage.getItem('sapphire_reels_data_version');
  const saved = localStorage.getItem('sapphire_reels_data');
  if (saved !== null && savedVersion === REELS_DATA_VERSION) {
    try {
      const legacyPosterMap = {
        "Photos/treatments/acne.jpg": "Photos/treatments/acne.jpg?v=20261205",
        "Photos/treatments/prp.jpg": "Photos/treatments/prp.jpg?v=20261205",
        "Photos/treatments/670314283_122212625606360851_3673288927463636939_n.jpg": "Photos/treatments/hydra facial delux.jpg",
        "Photos/treatments/743186544_122221328054360851_3914819105912498017_n.jpg": "Photos/treatments/gfc.jpg",
        "Photos/treatments/689495112_122215230932360851_8836278638910805268_n.jpg": "Photos/treatments/laser hair.jpg"
      };
      const parsed = JSON.parse(saved);
      if (Array.isArray(parsed) && parsed.length > 0) {
        return parsed.map(r => {
          if (!r) return r;
          const safeUrl = (!r.videoUrl || r.videoUrl.startsWith('blob:') || r.videoUrl.startsWith('data:'))
            ? 'Video/clinic-reel.mp4'
            : r.videoUrl;
          const safePoster = legacyPosterMap[r.poster] || r.poster || 'Photos/Logo.jpg';
          return { ...r, videoUrl: safeUrl, poster: safePoster };
        });
      }
    } catch (e) {
      console.error("Failed to parse stored reels, using defaults", e);
    }
  }
  return DEFAULT_REELS_DATA;
}

function saveStoredReels(reels) {
  localStorage.setItem('sapphire_reels_data', JSON.stringify(reels));
  localStorage.setItem('sapphire_reels_data_version', REELS_DATA_VERSION);
}
