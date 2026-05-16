# 🔄 Guide Refactoring & Maintenance - XCSM-Plugin

## 📌 Philosophie

```
"Continuous refactoring, not big rewrites"

Le code doit :
- Rester lisible et maintenable
- Supporter les changements continus
- Avoir une couverture de tests > 90%
- Respecter les patterns Laravel
- Documenter les changements
```

---

## 🏗️ ARCHITECTURE MAINTENABLE

### Principes SOLID

```
S - Single Responsibility Principle
   Une classe = Une raison de changer
   
   ✅ BON   : XcsmIFrameService (gère iFrame seulement)
   ❌ MAUVAIS : XcsmService (fait tout)

O - Open/Closed Principle
   Ouvert à l'extension, fermé à la modification
   
   ✅ BON   : Interface ISecurityProvider, 2 implementations
   ❌ MAUVAIS : Une classe monolithique avec switch statement

L - Liskov Substitution Principle
   Subclasses remplaçables par parent
   
   ✅ BON   : Tous les providers implémentent même contrat
   ❌ MAUVAIS : Signature différente dans subclass

I - Interface Segregation Principle
   Interfaces spécifiques, pas génériques
   
   ✅ BON   : iFrameProvider, WebhookProvider (séparés)
   ❌ MAUVAIS : XcsmProvider (fait tout)

D - Dependency Injection Principle
   Dépendances injectées, pas créées
   
   ✅ BON   : __construct(iFrameService $service)
   ❌ MAUVAIS : $service = new iFrameService()
```

### Structure des dossiers optimale

```
src/
├── Services/
│   ├── XcsmIFrameService.php      (core business logic)
│   ├── XcsmWebhookService.php     (webhook handling)
│   └── OfflineService.php         (offline-first logic)
├── Providers/
│   └── XcsmServiceProvider.php    (service registration)
├── Http/
│   ├── Controllers/
│   │   ├── StudioController.php   (iFrame display)
│   │   ├── ApiController.php      (REST API)
│   │   └── WebhookController.php  (webhooks)
│   ├── Middleware/
│   │   └── ApplyIFrameSecurityHeaders.php
│   └── Requests/
│       ├── StoreCourseRequest.php (validation)
│       └── StoreGranuleRequest.php
├── Models/
│   ├── Course.php
│   ├── Section.php
│   ├── Granule.php
│   └── Traits/
│       └── HasXcsmCourseId.php
├── Exceptions/
│   ├── XcsmException.php
│   ├── WebhookVerificationException.php
│   └── InvalidIFrameException.php
├── Traits/
│   └── ValidatesJWT.php
├── Enums/
│   ├── PostMessageAction.php
│   └── WebhookEvent.php
└── Helpers/
    ├── SecurityHelper.php
    └── CacheHelper.php
```

---

## 🧹 REFACTORING QUOTIDIEN

### Checklist avant chaque commit

```bash
# 1. Lint et style
./vendor/bin/pint --test

# 2. Static analysis
./vendor/bin/phpstan analyse src/ --level=9

# 3. Tests
./vendor/bin/phpunit

# 4. Code smell detection
php artisan code:smell

# 5. Security audit
php artisan security:audit
```

### Script d'automatisation

```bash
#!/bin/bash
# pre-commit-checks.sh

echo "🔍 Pre-commit checks..."

# 1. PHPStan (static analysis)
echo "  → PHPStan analysis..."
./vendor/bin/phpstan analyse src/ --level=9 || exit 1

# 2. Pint (code style)
echo "  → Code style checks..."
./vendor/bin/pint src/ || exit 1

# 3. Tests
echo "  → Running tests..."
./vendor/bin/phpunit --testsuite="Unit Tests" || exit 1

# 4. Commit check
echo "  ✅ All checks passed!"
```

### Outils recommandés

```json
{
  "require-dev": {
    "phpstan/phpstan": "^1.10",
    "laravel/pint": "^1.14",
    "phpunit/phpunit": "^11",
    "rector/rector": "^0.19",
    "symplify/astral": "^12"
  }
}
```

---

## 🔄 STRATÉGIE DE REFACTORING CONTINUE

### Amélioration graduée (Incremental)

```php
// AVANT (monolithique)
class XcsmService {
    public function processEverything() { ... } // 500 lignes
}

// APRÈS (séparé en étapes)
Étape 1: Extraire XcsmIFrameService
Étape 2: Extraire XcsmWebhookService
Étape 3: Extraire OfflineService
Étape 4: Extraire CacheService
```

**Important** : Faire 1 refactoring par PR, tester à chaque étape

### Pattern : Extract Method

```php
// AVANT
public function publishCourse($courseId) {
    // 1. Valider
    if (!$course = Course::find($courseId)) throw ...
    if (!auth()->user()->can('edit', $course)) throw ...
    
    // 2. Transformation
    $transformed = $this->transformer->transform($course);
    
    // 3. Envoi webhook
    $this->notifyDjango($transformed);
    
    // 4. Sync local
    $this->syncLocal($transformed);
}

// APRÈS
public function publishCourse($courseId) {
    $course = $this->validateCourseOwnership($courseId);
    $transformed = $this->transformCourse($course);
    $this->notifyDjango($transformed);
    $this->syncLocal($transformed);
}

private function validateCourseOwnership($courseId) {
    $course = Course::findOrFail($courseId);
    $this->authorize('edit', $course);
    return $course;
}

private function transformCourse(Course $course) {
    return $this->transformer->transform($course);
}
```

### Pattern : Extract Class

```php
// AVANT
class CourseController {
    public function show($id) {
        // Générer JWT
        // Générer URL iFrame
        // Appliquer sécurité
        // Cacher données
    }
}

// APRÈS
class CourseController {
    public function __construct(
        private XcsmIFrameService $iframeService
    ) {}
    
    public function show($id) {
        $iframeData = $this->iframeService->generateIFrameData($id);
        return view('xcsm.studio', $iframeData);
    }
}
```

---

## ✅ CODE REVIEW CHECKLIST

### Avant d'approuver une PR

```
[ ] Code Style
    [ ] Respecte PSR-12
    [ ] Pas de trailing spaces
    [ ] Variables nommées clairement
    
[ ] Architecture
    [ ] Single Responsibility appliquée
    [ ] Pas de duplication
    [ ] Dependencies injectées
    [ ] No magic numbers/strings
    
[ ] Sécurité
    [ ] Pas de SQL injection
    [ ] Pas de XSS vulnerabilities
    [ ] JWT validé si nécessaire
    [ ] CSRF protection si modifie DB
    
[ ] Performance
    [ ] Pas de N+1 queries
    [ ] Pas de heavy operations en boucle
    [ ] Cache utilisé si approprié
    
[ ] Tests
    [ ] Couverture > 90%
    [ ] Cas limites testés
    [ ] Tests d'erreur présents
    
[ ] Documentation
    [ ] PHPDoc complet
    [ ] README mis à jour
    [ ] Changelog généré
```

---

## 🐛 MAINTENANCE CORRECTIVE

### Signaler un bug

```markdown
## Bug Report Template

### Titre
[AREA] Description courte du bug

### Description
Ce qui s'est passé :
...

Ce qui devrait se passer :
...

### Reproduction
1. Aller à ...
2. Cliquer sur ...
3. Observer ...

### Logs
```
ERROR in logs/xcsm.log:
...
```

### Environnement
- PHP version: 8.3
- Laravel version: 11
- DB: MySQL 8.0
- OS: Ubuntu 22.04

### Sévérité
[ ] Critical (prod est down)
[ ] High (fonctionnalité majeure)
[ ] Medium (workaround existe)
[ ] Low (cosmétique)
```

### Processus de correction

```
1. Créer test qui reproduit le bug
2. Corriger le code
3. Vérifier que le test passe
4. Exécuter la suite complète
5. Commit : "fix: [ISSUE-123] Décrire le bug"
```

---

## 🚀 BACKWARD COMPATIBILITY

### Maintenir la compatibilité

```php
// ANCIEN API (deprecated)
public function getIFrameUrl($moodleId) { ... }

// NOUVEAU API
public function generateIFrameUrl($moodleId, $xcsmId) { ... }

// TRANSITION (1-2 versions)
public function getIFrameUrl($moodleId) {
    Log::warning('getIFrameUrl() deprecated, use generateIFrameUrl()');
    return $this->generateIFrameUrl($moodleId, null);
}

// APRÈS 2 versions : supprimer la vieille méthode
```

### Versioning Semantique

```
XCSM-Plugin v1.2.3
             ↑ ↑ ↑
             │ │ └─ Patch (bug fixes)
             │ └─── Minor (features, backward compatible)
             └───── Major (breaking changes)

Exemple de progression :
v1.0.0 → v1.0.1 (patch, bug fix)
v1.0.1 → v1.1.0 (minor, new feature)
v1.1.0 → v2.0.0 (major, breaking change)
```

---

## 📚 DÉPANNAGE PROBLÈMES COURANTS

### Problème 1 : Tests échouent après refactoring

```bash
# Scenario:
# - Refactorisé XcsmIFrameService
# - Tests unitaires échouent

# Solution:
1. Exécuter test spécifique avec logs
   ./vendor/bin/phpunit tests/Unit/XcsmIFrameServiceTest.php -v

2. Vérifier le changement de signature
   git diff src/Services/XcsmIFrameService.php

3. Adapter les tests
   git diff tests/Unit/

4. Re-exécuter
   ./vendor/bin/phpunit
```

### Problème 2 : Code duplication détecté

```bash
# PHPCPD détecte duplication
phpcpd src/

# Utiliser Rector pour extraire automatiquement
./vendor/bin/rector process src/ --dry-run
./vendor/bin/rector process src/
```

### Problème 3 : Performance dégradée après changement

```bash
# Profiler avant/après
php artisan tinker
>>> \Illuminate\Support\Facades\DB::enableQueryLog();
>>> // exécuter la fonction
>>> \Illuminate\Support\Facades\DB::getQueryLog();

# Ou utiliser Laravel Debugbar
composer require barryvdh/laravel-debugbar --dev
```

---

## 📊 GESTION DE LA DETTE TECHNIQUE

### Tracker la dette

```markdown
## Technical Debt Register

### Haute Priorité (Backlog Sprint actuel)
- [ ] [DEBT-01] Refactor massive XcsmService (est. 8h)
- [ ] [DEBT-02] Optimiser N+1 queries en search (est. 4h)

### Moyenne Priorité (Backlog 2-3 sprints)
- [ ] [DEBT-03] Migrer Config old vers new format (est. 6h)
- [ ] [DEBT-04] Ajouter type hints manquants (est. 4h)

### Basse Priorité (Backlog futur)
- [ ] [DEBT-05] Refactor offline cache architecture (est. 16h)
```

### Allouer du temps pour la dette

```
Sprint Planning:
- 70% = User stories/features
- 20% = Bug fixes
- 10% = Technical debt

Cela assure que le code ne se dégrade pas.
```

---

## 🔐 SÉCURITÉ CONTINUE

### Security Audit Checksum

```bash
#!/bin/bash
# security-audit.sh

echo "🔐 Security audit..."

# 1. Check dependencies
php artisan security:check

# 2. Check secrets in code
gitleaks detect --verbose

# 3. Check OWASP Top 10
php artisan code:security-scan

# 4. JWT security
grep -r "jwt" . --include="*.php" | grep -v test
```

---

## 📈 MONITORING DE QUALITÉ

### Dashboard SonarQube

```
Visiter : http://localhost:9000/projects

Métriques clés à surveiller :
- Coverage : >= 90%
- Code Smells : <= 50
- Security Hotspots : 0 critical
- Duplications : <= 5%
- Cognitive Complexity : <= 10 par méthode
```

### CI/CD Integration

```yaml
# .github/workflows/quality-gate.yml
name: Quality Gate

on: [pull_request]

jobs:
  quality:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v3
      
      - name: SonarQube Scan
        uses: SonarSource/sonarcloud-github-action@master
        
      - name: Check Quality Gate
        run: |
          STATUS=$(curl -s "https://sonarcloud.io/api/qualitygates/project_status?projectKey=xcsm-plugin" | jq -r '.projectStatus.status')
          if [ "$STATUS" != "OK" ]; then
            echo "❌ Quality gate failed!"
            exit 1
          fi
```

---

## 🎯 PLANNING LONG TERME

### Feuille de route (Roadmap)

```
Q1 2026 : Performance
- Optimiser search < 50ms
- Réduire size du bundle frontend
- Améliorer cache strategy

Q2 2026 : Scalability
- Implémenter read replicas
- Sharding de la BD
- Microservices si nécessaire

Q3 2026 : Features
- Machine learning pour recommend
- Collaboration real-time
- Advanced analytics

Q4 2026 : Stabilité
- Zero-downtime deployments
- Multi-region setup
- Disaster recovery drills
```

---

## 🎓 FORMATION D'ÉQUIPE

### Documentation requise

```
✓ INSTALLATION_GUIDE.md   (comment déployer)
✓ USER_GUIDE.md            (comment utiliser)
✓ DEPLOYMENT_GUIDE.md      (déploiement en prod)
✓ TESTING_GUIDE.md         (comment tester)
✓ ARCHITECTURE.md          (comment ça marche)
✓ API.md                   (endpoints disponibles)
✓ TROUBLESHOOTING.md       (common issues)
```

### Onboarding nouveau développeur

```bash
#!/bin/bash
# onboarding.sh

echo "👨‍💻 Onboarding developer..."

# 1. Clone repo
git clone ...
cd XCSM-Plugin

# 2. Install
composer install
npm install

# 3. Setup env
cp .env.example .env
php artisan key:generate

# 4. Setup DB
php artisan migrate

# 5. Run tests (must pass)
./vendor/bin/phpunit

# 6. Start dev server
php artisan serve

# 7. Read docs
echo "📚 Read the following docs:"
echo "   - INSTALLATION_GUIDE.md"
echo "   - ARCHITECTURE.md"
echo "   - XCSM_IFRAME_CONFORMITE.md"

echo "✅ Onboarding complete!"
```

---

## ✅ REFACTORING CLEANUP CHECKLIST

Avant de clôturer un sprint :

```
[ ] Pas de dead code
    grep -r "TODO\|FIXME\|XXX\|HACK" src/ tests/
    
[ ] Pas d'import inutilisé
    ./vendor/bin/pint --test
    
[ ] Pas de var_dump/dd laissés
    grep -r "var_dump\|dd(" src/
    
[ ] Pas de commentaires obsolètes
    grep -r "//.*" src/ | grep -v "//\s*@"
    
[ ] Tous les tests passent
    ./vendor/bin/phpunit
    
[ ] Code coverage stable ou en hausse
    ./vendor/bin/phpunit --coverage-text | tail -5
    
[ ] Documentation à jour
    Vérifier que CHANGELOG.md est complété
    
[ ] Performance benchmarks stables
    Comparer avant/après refactoring
    
[ ] No security regressions
    php artisan security:check
```

---

## 🎓 RESSOURCES

- [SOLID Principles](https://en.wikipedia.org/wiki/SOLID)
- [Refactoring.guru](https://refactoring.guru/)
- [Laravel Best Practices](https://github.com/alexeymezenin/laravel-best-practices)
- [12 Factor App](https://12factor.net/)
- [SemVer](https://semver.org/)

