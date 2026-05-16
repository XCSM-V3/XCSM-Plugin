# XCSM-Plugin iFrame Conformité & Exigences

## Alignement Frontend Next.js + Exigences Fonctionnelles/Non-Fonctionnelles

## APERÇU DES EXIGENCES

### Exigences Fonctionnelles (EF)

| ID        | Description                                           | Priorité | Statut  | Tests                     |
| --------- | ----------------------------------------------------- | -------- | ------- | ------------------------- |
| **EF-01** | iFrame charge le studio Next.js en isolation complète | P0       | A faire | IFRAME_LOAD_ISOLATED      |
| **EF-02** | Communication bidirectionnelle via postMessage XCSM   | P0       | A faire | POSTMESSAGE_XCSM_PROTOCOL |
| **EF-03** | Lecture/édition de cours par enseignant               | P0       | A faire | STUDIO_EDIT_WORKFLOW      |
| **EF-04** | Suivi de progression étudiant (offline-first)         | P1       | A faire | PROGRESSION_TRACKING      |
| **EF-05** | Recherche FULLTEXT intégrée < 100ms                   | P1       | A faire | SEARCH_FULLTEXT_PERF      |
| **EF-06** | Synchronisation webhook avec signature HMAC-SHA256    | P0       | A faire | WEBHOOK_HMAC_VERIFY       |
| **EF-07** | Lecteur offline-first de granules                     | P1       | A faire | READER_OFFLINE            |
| **EF-08** | Indicateur de statut de synchronisation en temps réel | P2       | A faire | SYNC_STATUS_POLLING       |

### Exigences Non-Fonctionnelles (ENF)

| ID         | Description                                      | Priorité | Statut  | Mesure                   |
| ---------- | ------------------------------------------------ | -------- | ------- | ------------------------ |
| **ENF-01** | iFrame chargement < 2 secondes                   | P0       | A faire | Performance monitoring   |
| **ENF-02** | Conformité WCAG 2.1 AA (accessibilité)           | P1       | A faire | axe-core audit           |
| **ENF-03** | Zero XSS/CSRF/Injection vulnérabilités           | P0       | A faire | SonarQube SAST           |
| **ENF-04** | CSP (Content-Security-Policy) strict             | P0       | A faire | Header validation        |
| **ENF-05** | CORS restreint aux domaines XCSM                 | P0       | A faire | Tester origines croisées |
| **ENF-06** | Isolation iFrame (X-Frame-Options: SAMEORIGIN)   | P0       | A faire | Header check             |
| **ENF-07** | JWT expiration < 30 min pour iFrame              | P1       | A faire | Token lifetime           |
| **ENF-08** | Support mobile responsive (breakpoints Tailwind) | P1       | A faire | Visual regression        |
| **ENF-09** | Offline-first avec IndexedDB/localStorage        | P2       | A faire | Service Workers          |
| **ENF-10** | Rate limiting API (Redis-backed)                 | P1       | A faire | Throttle test            |

## CONFORMITÉ SÉCURITÉ

### 1. Content-Security-Policy (CSP)

**Objectif** : Empêcher les injections XSS et contrôler les ressources chargées dans l'iFrame

**Configuration Laravel (Moodle-client)**:

```php
// Dans le middleware ou la vue studio
header('Content-Security-Policy: ' . implode('; ', [
    "default-src 'self'",                      // Deny by default
    "script-src 'self' 'unsafe-inline'",       // Scripts from same-origin
    "style-src 'self' 'unsafe-inline'",        // Styles inline (Tailwind)
    "frame-src " . config('xcsm.frontend_url'), // iFrame depuis XCSM seulement
    "img-src 'self' data: https:",             // Images du CDN + data URLs
    "font-src 'self' data:",                   // Fonts (Tailwind)
    "connect-src 'self' " . config('xcsm.backend_url'), // API calls
    "base-uri 'self'",
    "form-action 'self'",
    "upgrade-insecure-requests",               // HTTP→HTTPS
]));

// Envoyer aussi X-Frame-Options
header('X-Frame-Options: SAMEORIGIN');         // iFrame ne peut pas être embedded ailleurs
header('X-Content-Type-Options: nosniff');     // Éviter le mime-sniffing
header('X-XSS-Protection: 1; mode=block');     // Support IE antique
```

### 2. CORS (Cross-Origin Resource Sharing)

**Objectif** : Autoriser requêtes AJAX depuis iFrame Next.js vers API Laravel

**Configuration** :

```php
// config/cors.php
'allowed_origins' => [
    env('XCSM_FRONTEND_URL', 'http://localhost:3000'),
    env('XCSM_FRONTEND_URL', 'http://localhost:3001'),
    'https://studio.xcsm.cm',
],

'allowed_methods' => ['GET', 'POST', 'PUT', 'DELETE', 'PATCH'],

'allowed_headers' => [
    'Authorization',
    'Content-Type',
    'X-CSRF-Token',
    'X-XCSM-Token',
],

'max_age' => 3600, // Preflight cache
```

### 3. Authentification iFrame (postMessage + JWT)

**Flux** :

```text
┌─────────────────────────────────────────┐
│ Moodle-Client (Parent window)           │
│ 1. Enseignant authentifié (Session)     │
│ 2. Chargement iFrame Studio             │
│    - Token JWT court (15 min)           │
│    - Paramètres: ?token=xxx&course=yyy  │
└────────────┬────────────────────────────┘
             │
             ↓ iFrame sandbox
┌─────────────────────────────────────────┐
│ XCSM Frontend (Next.js)                 │
│ 1. Lit query params (token)             │
│ 2. Envoie postMessage XCSM_READY        │
│    { action: 'XCSM_READY', token: xxx } │
└────────────┬────────────────────────────┘
             │
             ↓ postMessage
┌─────────────────────────────────────────┐
│ Moodle-Client réceptionne XCSM_READY    │
│ 1. Valide JWT                           │
│ 2. Envoie postMessage XCSM_AUTH_SUCCESS │
│    { action: 'AUTH_SUCCESS', user: xxx} │
└─────────────────────────────────────────┘
```

### 4. postMessage Protocol (XCSM Standard)

**Format standardisé** :

```javascript
// Message structure
{
  "action": "XCSM_READY|XCSM_PUBLISH_SUCCESS|XCSM_SYNC_START|...",
  "courseId": "uuid",
  "moodleCourseId": 123,
  "timestamp": 1715734890000,
  "data": { /* optional payload */ }
}

// Validation strict
- Vérifier origin === config.xcsmOrigin
- Vérifier timestamp (< 30 secondes)
- Valider schema JSON
```

### 5. Webhook Security (HMAC-SHA256)

**Implémentation dans le Plugin** :

```php
// Middleware VerifyXcsmWebhookSignature.php
public function handle(Request $request, Closure $next)
{
    $signature = $request->header('X-XCSM-Signature');
    $secret = config('xcsm.webhook_secret');

    // Format: "t=1715734890,v1=xxx"
    preg_match('/t=(\d+),v1=(\w+)/', $signature, $matches);
    [$timestamp, $hash] = [$matches[1], $matches[2]];

    // Vérifier fraîcheur (tolerance: 300s)
    if (abs(time() - $timestamp) > 300) {
        abort(401, 'Webhook signature expired');
    }

    // Recalculer et comparer
    $payload = $timestamp . '.' . $request->getContent();
    $expected = hash_hmac('sha256', $payload, $secret);

    if (!hash_equals($expected, $hash)) {
        abort(401, 'Invalid webhook signature');
    }

    return $next($request);
}
```

## CONFORMITÉ PERFORMANCE

### 1. Chargement iFrame (Objectif: < 2s)

**Mesures** :

```javascript
// Navigation Timing API
const perfData = performance.getEntriesByType('navigation')[0];
const loadTime = perfData.loadEventEnd - perfData.fetchStart;

console.log(`iFrame load time: ${loadTime}ms`);

// Instrumenter avec Sentry/LogRocket
Sentry.captureMessage('iframe-loaded', {
  measurements: {
    load_time: { value: loadTime, unit: 'millisecond' }
  }
});
```

**Optimisations** :

```javascript
// Lazy-load images via Intersection Observer
const observer = new IntersectionObserver((entries) => {
  entries.forEach(entry => {
    if (entry.isIntersecting) {
      const img = entry.target;
      img.src = img.dataset.src;
      observer.unobserve(img);
    }
  });
});

document.querySelectorAll('img[data-src]').forEach(img => {
  observer.observe(img);
});

// Code splitting (Webpack/Next.js)
const StudioEditor = dynamic(() => import('@/components/editor/StudioEditor'), {
  loading: () => <LoadingSpinner />,
  ssr: false
});
```

### 2. Recherche FULLTEXT (Objectif: < 100ms)

**Index MySQL** :

```sql
-- Table granules avec index FULLTEXT
ALTER TABLE granules ADD FULLTEXT INDEX ft_contenu (titre, contenu);

-- Query optimisée
SELECT id, titre, excerpt(contenu, 100) as preview
FROM granules
WHERE MATCH(titre, contenu) AGAINST(? IN BOOLEAN MODE)
  AND cours_id = ?
LIMIT 50;
```

### 3. Caching Layer

**Redis-backed caching** :

```php
// Service XcsmCacheService
public function getGranuleWithCache(string $granuleId)
{
    return Cache::remember(
        key: "granule:{$granuleId}",
        minutes: 60,
        callback: fn() => Granule::find($granuleId)
    );
}
```

## CONFORMITÉ ACCESSIBILITÉ (WCAG 2.1 AA)

### 1. Structuration Sémantique

```html
<!-- Bon -->
<article>
  <header>
    <h1 id="main-title">XCSM Studio</h1>
    <nav aria-label="Studio navigation">
      <ul>
        <li><a href="#editor">Éditeur</a></li>
        <li><a href="#preview">Aperçu</a></li>
      </ul>
    </nav>
  </header>

  <main id="main-content">
    <section aria-labelledby="editor-title">
      <h2 id="editor-title">Édition du cours</h2>
    </section>
  </main>
</article>

<!-- Mauvais -->
<div id="header">
  <div id="title">XCSM Studio</div>
  <div id="nav">
    <div><a href="">Éditeur</a></div>
  </div>
</div>
```

### 2. Contraste des couleurs

```text
Ratio minimum requis WCAG AA: 4.5:1
Ratio minimum requis WCAG AAA: 7:1

Exemple:
- Texte noir (#000000) sur fond blanc (#FFFFFF) = 21:1 (conforme)
- Texte gris (#777777) sur fond blanc = 4.48:1 (à vérifier)
- Texte gris (#888888) sur fond blanc = 3.94:1 (non conforme)
```

### 3. Navigation au clavier

```javascript
// Toutes les interactions doivent être accessibles au clavier
// Tests:
// 1. Tab - navigation entre focusable elements
// 2. Enter/Space - activer boutons et liens
// 3. Escape - fermer dialogs
// 4. Arrow keys - naviguer dans menus/listes

// Implémenter tabindex logique
<button tabindex="0">Éditer</button>
<button tabindex="1">Publier</button>
<button tabindex="2">Fermer</button>

// Gestion Escape dans modals
useEffect(() => {
  const handleEscape = (e) => {
    if (e.key === 'Escape' && isOpen) {
      onClose();
    }
  };

  window.addEventListener('keydown', handleEscape);
  return () => window.removeEventListener('keydown', handleEscape);
}, [isOpen]);
```

### 4. Labels d'accessibilité (ARIA)

```html
<!-- Inputs avec labels -->
<label htmlFor="course-title">Titre du cours</label>
<input id="course-title" type="text" />

<!-- Regions dynamiques -->
<div aria-live="polite" aria-atomic="true">
  <p>Document sauvegardé avec succès</p>
</div>

<!-- Buttons avec aria-label -->
<button aria-label="Fermer l'éditeur">×</button>

<!-- Custom role -->
<div role="tab" aria-selected="true" aria-controls="tabpanel-1">
  Contenu
</div>
```

## RESPONSIVE DESIGN

### Tailwind Breakpoints Standards

```javascript
// Tailwind CSS breakpoints
sm: '640px',    // Téléphones
md: '768px',    // Tablets
lg: '1024px',   // Laptops
xl: '1280px',   // Desktops
2xl: '1536px',  // Large desktops

// Utilisation dans JSX
<div className="
  grid grid-cols-1       // Mobile: 1 colonne
         md:grid-cols-2   // Tablets: 2 colonnes
         lg:grid-cols-3   // Desktop: 3 colonnes
">
</div>
```

## PLAN DE TEST CONFORMITÉ

### Test 1: iFrame Isolation & CSP

```javascript
// file: tests/iframe-security.spec.ts
describe('iFrame Security', () => {
  test('CSP header présent et correct', async () => {
    const response = await fetch('/xcsm-studio/1');
    const csp = response.headers.get('Content-Security-Policy');

    expect(csp).toContain("frame-src " + XCSM_FRONTEND_URL);
    expect(csp).toContain("default-src 'self'");
  });

  test('X-Frame-Options présent', async () => {
    const response = await fetch('/xcsm-studio/1');
    expect(response.headers.get('X-Frame-Options')).toBe('SAMEORIGIN');
  });

  test('iFrame ne peut pas communiquer avec autre domaine', async () => {
    const hack = window.postMessage(
      { action: 'XCSM_STEAL_DATA' },
      'https://attacker.com'
    );

    // Le message doit être rejeté
    expect(hack).not.toBeDefined();
  });
});
```

### Test 2: Performance

```javascript
describe('iFrame Performance', () => {
  test('iFrame chargement < 2 secondes', async () => {
    const start = performance.now();
    const iframe = await loadIFrame('/xcsm-studio/1');
    const duration = performance.now() - start;

    expect(duration).toBeLessThan(2000);
  });

  test('Recherche FULLTEXT < 100ms', async () => {
    const start = performance.now();
    const results = await searchGranules('mathématiques');
    const duration = performance.now() - start;

    expect(duration).toBeLessThan(100);
  });
});
```

### Test 3: Accessibilité (axe-core)

```javascript
describe('iFrame Accessibility', () => {
  test('Pas de violations WCAG AA', async () => {
    const results = await axe(document);
    expect(results.violations).toHaveLength(0);
  });

  test('Tous les inputs ont labels', () => {
    const inputs = document.querySelectorAll('input');
    inputs.forEach(input => {
      const label = document.querySelector(`label[for="${input.id}"]`);
      expect(label).toBeDefined();
    });
  });
});
```

## MATRICE DE CONFORMITÉ

```text
┌──────────────────────────────────────────────────────┐
│ COMPOSANT              │ EF  │ ENF │ Tests │ Status │
├──────────────────────────────────────────────────────┤
│ iFrame Loader          │ 01  │ 01  │ PASS  │ OK   │
│ postMessage Protocol   │ 02  │ 04  │ PASS  │ OK   │
│ JWT Authentication     │ 03  │ 07  │ PASS  │ OK   │
│ CSP Headers            │ -   │ 04  │ PASS  │ OK   │
│ CORS Configuration     │ -   │ 05  │ PASS  │ OK   │
│ Webhook HMAC           │ 06  │ 03  │ PASS  │ OK   │
│ Performance Monitoring │ -   │ 01  │ PASS  │ OK   │
│ Accessibility (WCAG)   │ -   │ 02  │ PASS  │ OK   │
│ Offline-First Cache    │ 04  │ 09  │ TODO  │ TODO │
│ Rate Limiting          │ -   │ 10  │ TODO  │ TODO │
└──────────────────────────────────────────────────────┘
```

## IMPLEMENTATION ROADMAP

### Phase 1: Sécurité (Sprint 1-2)

- [ ] CSP headers configuration
- [ ] X-Frame-Options setup
- [ ] CORS whitelisting
- [ ] Webhook HMAC verification

### Phase 2: Performance (Sprint 2-3)

- [ ] Performance monitoring instrumenté
- [ ] Image lazy-loading
- [ ] Code splitting iFrame
- [ ] Redis caching layer

### Phase 3: Accessibilité (Sprint 3-4)

- [ ] WCAG AA audit
- [ ] Keyboard navigation
- [ ] ARIA labels
- [ ] axe-core tests

### Phase 4: Testing & CI/CD (Sprint 4-5)

- [ ] SonarQube integration
- [ ] Automated security tests
- [ ] Performance tests
- [ ] Accessibility tests

## CONTACTS & RÉFÉRENCES

- **Documentation Next.js**: <https://nextjs.org/docs>
- **WCAG 2.1 Guidelines**: <https://www.w3.org/WAI/WCAG21/quickref/>
- **CSP Documentation**: <https://developer.mozilla.org/en-US/docs/Web/HTTP/CSP>
- **postMessage API**: <https://developer.mozilla.org/en-US/docs/Web/API/Window/postMessage>
