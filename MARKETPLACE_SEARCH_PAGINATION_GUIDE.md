# Guide d'implémentation - Recherche, Pagination et Validation Symfony

## 🎯 Objectives Completés

✅ **Recherche dynamique** - Recherche par nom et description  
✅ **Pagination côté serveur** - 12 produits par page  
✅ **Filtres** - Par catégorie et type  
✅ **Validation Symfony** - Contraintes Doctrine uniquement  
✅ **Affichage des erreurs** - Messages détaillés dans les templates  
✅ **Sans validation HTML5** - Attributs `novalidate` sur les formulaires  

---

## 📁 Fichiers Modifiés

### 1. **Entité Produit** (`src/Entity/Produit.php`)
Ajout des contraintes de validation Symfony :
- `nom` : NotBlank, Length(3-255)
- `description` : NotBlank, Length(10-255)
- `prix` : NotBlank, Positive, Type(float)
- `type` : NotBlank, Length(2-255)
- `categorie` : Length(max: 255)

### 2. **Repository Produit** (`src/Repository/ProduitRepository.php`)
Ajout de 3 nouvelles méthodes :
- `searchPaginated()` - Recherche avec pagination et filtres
- `findDistinctCategories()` - Récupère les catégories existantes
- `findDistinctTypes()` - Récupère les types existants

### 3. **Contrôleur Produit** (`src/Controller/ProduitController.php`)
Modifications majeures :
- Nouvelle méthode `marketplace()` avec recherche et pagination
- Intégration du ValidatorInterface
- Méthodes protégées pour validation d'images et gestion de fichiers
- Suppression de la validation formulaire (`form->isValid()`)
- Validation manuelle avec affichage des erreurs flash

### 4. **Templates Produit**
- `templates/produit/new.html.twig` - Création avec validation serveur
- `templates/produit/edit.html.twig` - Modification avec modal de suppression
- `templates/frontend/marketplace/index.html.twig` - Marketplace avec recherche/pagination

---

## 🔍 Fonctionnalités Implémentées

### A. Recherche et Pagination

**URL de base:**
```
/produit/marketplace
```

**Paramètres disponibles:**
- `search` - Recherche par nom ou description
- `categorie` - Filtrer par catégorie
- `type` - Filtrer par type
- `page` - Numéro de page (défaut: 1)

**Exemple complet:**
```
/produit/marketplace?search=cours&categorie=Web&type=Cours&page=2
```

### B. Validation Côté Serveur

Les validations se font **uniquement en PHP**, via les contraintes Symfony :

```php
// Exemple dans l'entité
#[Assert\NotBlank(message: 'Le nom ne peut pas être vide')]
#[Assert\Length(min: 3, max: 255)]
private ?string $nom = null;
```

**Pas de validation en HTML :**
```twig
{# Incorrect ❌ #}
{{ form_widget(form.nom, {'attr': {'required': true}}) }}

{# Correct ✅ #}
{{ form_widget(form.nom, {'attr': {'required': false}}) }}
```

### C. Affichage des Erreurs

Les erreurs de validation s'affichent via les messages flash :

```twig
{# Dans le template #}
{% for label, messages in app.flashes %}
    {% for message in messages %}
        <div class="alert alert-{{ label }}">
            {{ message }}
        </div>
    {% endfor %}
{% endfor %}
```

Les erreurs sont aussi affichées sous chaque champ :

```twig
{% if form.nom.vars.errors|length %}
    <div class="invalid-feedback d-block">
        {% for error in form.nom.vars.errors %}
            {{ error.message }}
        {% endfor %}
    </div>
{% endif %}
```

---

## 🚀 Comment Tester

### 1. **Accéder à la Marketplace**
```
http://localhost:8000/produit/marketplace
```

### 2. **Tester la Recherche**
- Entrez un nom de produit dans la barre de recherche
- La page se récharge avec les résultats filtrés

### 3. **Tester les Filtres**
- Sélectionnez une catégorie/type dans les dropdowns
- Combinez avec une recherche pour affiner

### 4. **Tester la Pagination**
- Créez plusieurs produits (20+)
- Naviguez entre les pages
- Remarquez que les filtres/recherche sont conservés

### 5. **Tester la Validation - Création**
```
http://localhost:8000/produit/new
```

Essayez de :
- Laisser un champ vide → Erreur
- Entrer un nom trop court (< 3 caractères) → Erreur
- Entrer une description trop courte (< 10 caractères) → Erreur
- Entrer un prix négatif → Erreur
- Uploader une image .exe → Erreur
- Tout remplir correctement → Créé avec succès ✅

### 6. **Tester la Validation - Modification**
```
http://localhost:8000/produit/{id}/edit
```

Même tests que la création.

---

## 📊 Architecture Schématique

```
┌─────────────────────────────────┐
│   Request (URL) : /marketplace  │
└──────────────┬──────────────────┘
               │
               ▼
┌─────────────────────────────────┐
│  ProduitController::marketplace  │
│  - Récupère les paramètres      │
│  - Appelle le repository        │
└──────────────┬──────────────────┘
               │
               ▼
┌─────────────────────────────────┐
│ ProduitRepository::searchPaginated
│ - Query Doctrine                │
│ - Filtre search/categorie/type  │
│ - Pagination                    │
└──────────────┬──────────────────┘
               │
               ▼
┌─────────────────────────────────┐
│  Twig Template (marketplace)    │
│  - Affiche les produits         │
│  - Pagination links             │
│  - Formulaire de recherche      │
└─────────────────────────────────┘
```

## 📝 Exemple de Code - Validation Manuelle

```php
// Dans le contrôleur
if ($form->isSubmitted()) {
    // Validation des données d'entité (Symfony)
    $errors = $validator->validate($produit);
    
    // Validation du fichier image (personnalisée)
    $imageErrors = $this->validateImageFile($imageFile);

    // Si pas d'erreurs, tout est bon
    if (count($errors) === 0 && count($imageErrors) === 0) {
        // Traiter et sauvegarder
        $entityManager->persist($produit);
        $entityManager->flush();
        $this->addFlash('success', 'Produit créé !');
    } else {
        // Afficher les erreurs
        foreach ($errors as $error) {
            $this->addFlash('error', $error->getMessage());
        }
    }
}
```

## 🎨 Interface Utilisateur

### Marketplace
- Logo + Titre
- **Formulaire de recherche** avec 3 champs
  - Recherche texte
  - Dropdown catégories (dynamique)
  - Dropdown types (dynamique)
- **Affichage des résultats**
  - Grille responsive 4 colonnes → 2 → 1 mobile
  - Cartes produit avec image, badges, prix
  - Boutons "Voir détails" et "Ajouter au panier"
- **Pagination**
  - Numéros de page
  - Boutons Suivant/Précédent
  - Info "Page X/Y"

### Création/Modification
- Champs avec icônes
- Messages d'aide sous les champs
- Erreurs en rouge
- Validation côté serveur uniquement

---

## ✅ Checklist d'Intégration

- [ ] Base de données vérifiée (table `produit` existe)
- [ ] Entity `Produit` avec validations importées
- [ ] Repository avec 3 nouvelles méthodes
- [ ] Contrôleur ProduitController mis à jour
- [ ] Formulaires sans attributs `required` HTML5
- [ ] Templates new.html.twig et edit.html.twig remplacés
- [ ] Marketplace template créé/remplacé
- [ ] Tester la création de produit
- [ ] Tester la modification de produit
- [ ] Tester la recherche et pagination
- [ ] Tester les filtres
- [ ] Tester la validation (erreurs)
- [ ] Tester l'upload d'image

---

## 🐛 Dépannage

### Erreur: "Cannot access property 'errors' of non-existent entity"
**Cause:** L'entité n'a pas de contraintes de validation  
**Solution:** Vérifiez que `use Symfony\Component\Validator\Constraints as Assert;` est présent

### Les filtres ne s'affichent pas (dropdowns vides)
**Cause:** Aucun produit en base de données  
**Solution:** Créez des produits d'abord, ou insérez-les manuellement en BD

### Les images ne s'affichent pas après upload
**Cause:** L'attribut `asset()` n'est pas utilisé ou le chemin est incorrect  
**Solution:** Vérifiez `{{ asset('uploads/' ~ produit.image) }}` dans le template

### La pagination ne fonctionne pas
**Cause:** Paramètre `page` pas passé à la méthode `searchPaginated()`  
**Solution:** Vérifiez que `?page=2` est dans l'URL

---

## 📚 Resources

- **Symfony Validator:** https://symfony.com/doc/current/validation.html
- **Doctrine QueryBuilder:** https://www.doctrine-project.org/projects/doctrine-orm/en/2.13/reference/query-builder.html
- **Twig Forms:** https://symfony.com/doc/current/form/form_customization.html

---

**Créé le:** 6 février 2026  
**Framework:** Symfony 8.0+  
**PHP:** 8.4+  
**Bootstrap:** 5.x
