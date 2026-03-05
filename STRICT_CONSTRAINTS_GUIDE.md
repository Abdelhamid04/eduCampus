# Contraintes Strictes Produit - Documentation Complète

## 🎯 Vue d'ensemble

Ce document décrit l'implémentation des contraintes strictes côté serveur pour les champs **type** et **catégorie** du produit. **Aucune validation HTML5 ou JavaScript** n'est utilisée - tout se fait en PHP/Symfony.

---

## 📋 Contraintes Implémentées

### 1. Champ **Type** (Obligatoire)
- **Valeurs autorisées** : `Product`, `PDS`, `Compactus`, `Paperback`
- **Respect de la casse** : OUI (strcmp exact)
- **Validateur Symfony** : `Assert\Choice` avec `strict: true`
- **Message d'erreur personnalisé** : 
  ```
  Le type "xxx" n'est pas valide. Choisissez parmi : Product, PDS, Compactus, Paperback
  ```

### 2. Champ **Catégorie** (Obligatoire)
- **Valeurs autorisées** : `Software`, `Finance`, `Food`, `Design`, `Web Development`, `Information Technology`, `Science`
- **Respect de la casse** : OUI
- **Validateur Symfony** : `Assert\Choice` avec `strict: true`
- **Message d'erreur personnalisé** :
  ```
  La catégorie "xxx" n'est pas valide. Choisissez parmi la liste disponible
  ```

---

## 🔧 Fichiers Modifiés

### 1. **src/Entity/Produit.php**
```php
#[ORM\Column(length: 255)]
#[Assert\NotBlank(message: 'Le type du produit est obligatoire')]
#[Assert\Choice(
    choices: ['Product', 'PDS', 'Compactus', 'Paperback'],
    message: 'Le type "{{ value }}" n\'est pas valide. ...',
    strict: true
)]
private ?string $type = null;

#[ORM\Column(length: 255, nullable: false)]
#[Assert\NotBlank(message: 'La catégorie est obligatoire')]
#[Assert\Choice(
    choices: ['Software', 'Finance', 'Food', 'Design', ...],
    message: 'La catégorie "{{ value }}" n\'est pas valide. ...',
    strict: true
)]
private ?string $categorie = null;
```

**Changements clés:**
- Catégorie n'est plus `nullable: true` → `nullable: false`
- Deux champs maintenant **obligatoires**
- `strict: true` = respect exact de la casse

### 2. **src/Form/ProduitType.php**
```php
class ProduitType extends AbstractType
{
    public const TYPES = ['Product', 'PDS', 'Compactus', 'Paperback'];
    public const CATEGORIES = ['Software', 'Finance', ...];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // ...
        ->add('type', ChoiceType::class, [
            'placeholder' => '-- Sélectionnez un type --',
            'choices' => array_combine(self::TYPES, self::TYPES),
        ])
        ->add('categorie', ChoiceType::class, [
            'placeholder' => '-- Sélectionnez une catégorie --',
            'choices' => array_combine(self::CATEGORIES, self::CATEGORIES),
        ])
    }
}
```

**Changements clés:**
- `TextType` → `ChoiceType` pour type et catégorie
- Champs dropdown (select HTML) au lieu de input texte libre
- `array_combine()` = clé ET valeur identiques (format attendu)
- `form-select` classe Bootstrap au lieu de `form-control`

### 3. **src/Controller/ProduitController.php**
- **Aucun changement logique** = validation déjà faite via ValidatorInterface
- Affichage des erreurs Choice via les messages flash existants

### 4. **templates/produit/new.html.twig** & **edit.html.twig**
```twig
{{ form_label(form.type, 'Type *') }}
{{ form_widget(form.type, {'attr': {'class': 'form-select'}}) }}
<small>Choisissez parmi : Product, PDS, Compactus, Paperback</small>
{% if form.type.vars.errors|length %}
    <div class="invalid-feedback">
        {% for error in form.type.vars.errors %}
            {{ error.message }}
        {% endfor %}
    </div>
{% endif %}
```

**Changements clés:**
- `form-select` au lieu de `form-control`
- Astérisque `*` indiquant champ obligatoire
- Messages d'aide affichent les valeurs autorisées
- Affichage des erreurs de validation Choice

---

## 🚀 Comment Tester

### Test 1 : Accédez à la création produit
```
http://localhost:8000/produit/new
```

### Test 2 : Essayez un type invalide
1. Ouvrez les DevTools → Éléments
2. Modifiez le dropdown (`<select name="product_form[type]">`)
3. Changez "Product" en "InvalidType" manuellement
4. Soumettez le formulaire

**Résultat attendu :**
```
Erreur : Le type "InvalidType" n'est pas valide. Choisissez parmi : Product, PDS, Compactus, Paperback
```

### Test 3 : Essayez une catégorie invalide
Même procédure que Test 2 avec la catégorie.

**Résultat attendu :**
```
Erreur : La catégorie "InvalidCategory" n'est pas valide. Choisissez parmi la liste disponible
```

### Test 4 : Laissez un champ vide
1. Ne sélectionnez rien dans Type
2. Soumettez

**Résultat attendu :**
```
Erreur : Le type du produit est obligatoire
```

### Test 5 : Cas de casse invalide
Même si les DevTools ne le permettent pas (dropdown), le serveur validera :
- "product" (minuscule) → **REJETÉ** (doit être "Product")
- "PRODUCT" (majuscule) → **REJETÉ** (doit être "Product")

### Test 6 : Données valides
1. Sélectionnez "Product" et "Software"
2. Remplissez les autres champs correctement
3. Soumettez

**Résultat attendu:** Produit créé ✅

---

## 🎨 Interface Utilisateur

### Avant (Ancien code)
```
Type: [           ] (input texte libre)
Catégorie: [           ] (input texte libre)
Message d'aide: "Minimum 2 caractères, maximum 255"
```

### Après (Nouveau code)
```
Type *: [-- Sélectionnez un type --    ▼] (dropdown)
        Choisissez parmi : Product, PDS, Compactus, Paperback

Catégorie *: [-- Sélectionnez une catégorie -- ▼] (dropdown)
             Options : Software, Finance, Food, Design, Web Development, Information Technology, Science
```

---

## 🔐 Sécurité - Pourquoi `strict: true`?

### Sans `strict: true` (DANGEREUX)
```php
#[Assert\Choice(choices: ['0', '1', '2'])]
```
- `"1"` == `1` → ACCEPTE (comparaison type loose)
- Risque d'injection

### Avec `strict: true` (SÛRE)
```php
#[Assert\Choice(choices: ['Product', 'PDS'], strict: true)]
```
- `"Product"` === `"Product"` → ACCEPTE (comparaison exacte)
- `"product"` === `"Product"` → REJETTE
- **Aucune conversion de type**

---

## 📊 Architecture Validation

```
┌─────────────────────────────────┐
│  Formulaire HTML (Dropdown)     │
│  <select name="type">           │
│    <option value="Product">...  │
│    <option value="PDS">...      │
│  </select>                      │
└──────────────┬──────────────────┘
               │
               ▼
┌─────────────────────────────────┐
│  ProduitType::buildForm()       │
│  - Définit les ChoiceType       │
│  - Placeholder obligatoire      │
│  - Constantes TYPES/CATEGORIES  │
└──────────────┬──────────────────┘
               │
               ▼
┌─────────────────────────────────┐
│  Soumission POST au contrôleur  │
│  $_POST['produit'][type] = val  │
└──────────────┬──────────────────┘
               │
               ▼
┌─────────────────────────────────┐
│  ValidatorInterface::validate() │
│  - Vérifie les contraintes      │
│  - Assert\Choice strict         │
│  - Génère ConstraintViolations  │
└──────────────┬──────────────────┘
               │
        ┌──────┴──────┐
        │             │
    Valide          Invalide
        │             │
        ▼             ▼
       ✅         ❌ Flash error
     Sauvegarde  Affiche erreur
```

---

## 🛠️ Maintenance

### Ajouter une nouvelle catégorie
1. Modifier `ProduitType::CATEGORIES`
2. Modifier l'entité `Produit.php` - mettre à jour `Assert\Choice`
3. Aucun changement base de données (type `varchar`)

**Exemple:**
```php
// ProduitType.php
public const CATEGORIES = [
    'Software', 
    'Finance', 
    'Food', 
    'Design', 
    'Web Development', 
    'Information Technology', 
    'Science',
    'Education' // nouveau
];

// Produit.php
#[Assert\Choice(
    choices: [
        'Software', 'Finance', 'Food', 'Design', 
        'Web Development', 'Information Technology', 'Science',
        'Education' // nouveau
    ]
)]
```

### Migration BDD (si catégorie n'était pas NOT NULL)
```sql
-- Ajouter une valeur par défaut avant de passer à NOT NULL
ALTER TABLE produit MODIFY categorie VARCHAR(255) NOT NULL DEFAULT 'Software';
-- Puis mettre à jour les existants si NULL
UPDATE produit SET categorie = 'Software' WHERE categorie IS NULL;
```

---

## ✅ Checklist de Validation

- [ ] Entity Produit a `Assert\Choice` pour type et categorie
- [ ] ProduitType.php a TYPES et CATEGORIES constantes
- [ ] ChoiceType utilisé pour type et categorie (pas TextType)
- [ ] Templates new.html.twig updated avec form-select
- [ ] Templates edit.html.twig updated avec form-select
- [ ] Pas de `required` HTML5 (déjà validé serverside)
- [ ] Messages d'aide affichent les valeurs autorisées
- [ ] Erreurs Choice affichées correctement dans les templates
- [ ] Marketplace teste les filtres avec nouvelles catégories/types
- [ ] Création produit rejecte type/categorie invalides
- [ ] Modification produit respecte contraintes

---

## 🐛 Dépannage

### Erreur : "The choice "Product" is invalid"
**Cause:** Cas différent (e.g., "product" au lieu de "Product")  
**Solution:** Vérifier `strict: true` dans Assert\Choice

### Dropdown vide dans le formulaire
**Cause:** `array_combine()` n'a pas les bonnes valeurs  
**Solution:** Vérifier ProduitType::TYPES et ::CATEGORIES

### Marketplace liste de produits vide
**Cause:** Aucun produit avec les nouvelles catégories/types  
**Solution:** Créer des produits avec les bonnes valeurs

### Message d'erreur ne s'affiche pas
**Cause:** Template n'affiche pas `form.type.vars.errors`  
**Solution:** Vérifier que le Twig boucle sur les erreurs

---

## 📚 Resources Symfony

- **Assert\Choice:** https://symfony.com/doc/current/reference/constraints/Choice.html
- **ChoiceType:** https://symfony.com/doc/current/reference/forms/types/choice.html
- **Form Validation:** https://symfony.com/doc/current/form/form_customization.html

---

**Créé le:** 6 février 2026  
**Framework:** Symfony 8.0+  
**Approche:** Validation côté serveur uniquement (stricte)  
**Respect de casse:** OUI (`strict: true`)
