# Tests de Validation - Script de Vérification

## Quick Test Suite pour Contraintes Strictes

Ce guide vous permet de tester rapidement toutes les contraintes implémentées.

---

## 🧪 Test 1 : Type valide (Product)
```
Endpoint: POST /produit/new
Données:
  product_form[nom] = "Mon Produit"
  product_form[description] = "Description valide"
  product_form[prix] = "99.99"
  product_form[type] = "Product"
  product_form[categorie] = "Software"

Résultat attendu: ✅ Produit créé
```

---

## 🧪 Test 2 : Type invalide (lowercase)
```
Endpoint: POST /produit/new
Données:
  product_form[nom] = "Mon Produit"
  product_form[description] = "Description valide"
  product_form[prix] = "99.99"
  product_form[type] = "product"  ❌ lowercase
  product_form[categorie] = "Software"

Résultat attendu:
  ❌ Le type "product" n'est pas valide. Choisissez parmi : Product, PDS, Compactus, Paperback
```

---

## 🧪 Test 3 : Type invalide (typo)
```
Endpoint: POST /produit/new
Données:
  product_form[nom] = "Mon Produit"
  product_form[description] = "Description valide"
  product_form[prix] = "99.99"
  product_form[type] = "Produit"  ❌ typo française
  product_form[categorie] = "Software"

Résultat attendu:
  ❌ Le type "Produit" n'est pas valide. Choisissez parmi : Product, PDS, Compactus, Paperback
```

---

## 🧪 Test 4 : Catégorie invalide
```
Endpoint: POST /produit/new
Données:
  product_form[nom] = "Mon Produit"
  product_form[description] = "Description valide"
  product_form[prix] = "99.99"
  product_form[type] = "Product"
  product_form[categorie] = "InvalidCategory"  ❌

Résultat attendu:
  ❌ La catégorie "InvalidCategory" n'est pas valide. Choisissez parmi : Software, Finance, Food, Design, Web Development, Information Technology, Science
```

---

## 🧪 Test 5 : Type vide
```
Endpoint: POST /produit/new
Données:
  product_form[nom] = "Mon Produit"
  product_form[description] = "Description valide"
  product_form[prix] = "99.99"
  product_form[type] = ""  ❌ vide
  product_form[categorie] = "Software"

Résultat attendu:
  ❌ Le type du produit est obligatoire
```

---

## 🧪 Test 6 : Catégorie vide
```
Endpoint: POST /produit/new
Données:
  product_form[nom] = "Mon Produit"
  product_form[description] = "Description valide"
  product_form[prix] = "99.99"
  product_form[type] = "Product"
  product_form[categorie] = ""  ❌ vide

Résultat attendu:
  ❌ La catégorie est obligatoire
```

---

## 🧪 Test 7 : Catégorie avec casse incorrecte
```
Endpoint: POST /produit/new
Données:
  product_form[nom] = "Mon Produit"
  product_form[description] = "Description valide"
  product_form[prix] = "99.99"
  product_form[type] = "Product"
  product_form[categorie] = "software"  ❌ lowercase

Résultat attendu:
  ❌ La catégorie "software" n'est pas valide. Choisissez parmi : Software, Finance, Food, Design, Web Development, Information Technology, Science
```

---

## 🧪 Test 8 : Tous les types valides
Tester chaque valeur correcte:

```
✅ Test A: product_form[type] = "Product" → Succès
✅ Test B: product_form[type] = "PDS" → Succès
✅ Test C: product_form[type] = "Compactus" → Succès
✅ Test D: product_form[type] = "Paperback" → Succès
```

---

## 🧪 Test 9 : Toutes les catégories valides
```
✅ Test A: product_form[categorie] = "Software" → Succès
✅ Test B: product_form[categorie] = "Finance" → Succès
✅ Test C: product_form[categorie] = "Food" → Succès
✅ Test D: product_form[categorie] = "Design" → Succès
✅ Test E: product_form[categorie] = "Web Development" → Succès
✅ Test F: product_form[categorie] = "Information Technology" → Succès
✅ Test G: product_form[categorie] = "Science" → Succès
```

---

## 🧪 Test 10 : Modification produit existant
```
Endpoint: POST /produit/1/edit (ou ID valide)
Données:
  product_form[nom] = "Nom modifié"
  product_form[description] = "Description modifiée"
  product_form[prix] = "149.99"
  product_form[type] = "PDS"  ✅ Type différent
  product_form[categorie] = "Design"  ✅ Catégorie différente

Résultat attendu: ✅ Produit modifié avec nouvelles valeurs
```

---

## 🧪 Test 11 : Marketplace filtre par Type
```
Endpoint: GET /produit/marketplace?type=Product
Résultat attendu:
  - Affiche uniquement les produits type="Product"
  - Dropdown Type affiche "Product" comme sélectionné
```

---

## 🧪 Test 12 : Marketplace filtre par Catégorie
```
Endpoint: GET /produit/marketplace?categorie=Software
Résultat attendu:
  - Affiche uniquement les produits categorie="Software"
  - Dropdown Catégorie affiche "Software" comme sélectionné
```

---

## 🧪 Test 13 : Marketplace filtre combiné
```
Endpoint: GET /produit/marketplace?type=Product&categorie=Software
Résultat attendu:
  - Affiche produits avec BOTH type="Product" AND categorie="Software"
  - Les deux dropdowns affichent les sélections
```

---

## 🧪 Test 14 : Utiliser le formulaire dropdown (pas cURL)
```
1. Ouvrir http://localhost:8000/produit/new
2. Vérifier que Type affiche dropdown avec 4 options
3. Vérifier que Catégorie affiche dropdown avec 7 options
4. Sélectionner une valeur invalide via DevTools
5. Soumettre → Doit afficher erreur
```

---

## 🧪 Test 15 : Vérifier message d'erreur HTML
```
1. Créer un produit avec type="InvalidType"
2. Soumettre
3. Vérifier que le message d'erreur est affiché:
   - Classe CSS: "invalid-feedback"
   - Texte: "Le type \"InvalidType\" n'est pas valide..."
```

---

## 🔧 Script cURL pour Test Rapide

### Valide
```bash
curl -X POST http://localhost:8000/produit/new \
  -F "product_form[nom]=Test Produit" \
  -F "product_form[description]=Description test" \
  -F "product_form[prix]=99.99" \
  -F "product_form[type]=Product" \
  -F "product_form[categorie]=Software"
```

### Invalide (type lowercase)
```bash
curl -X POST http://localhost:8000/produit/new \
  -F "product_form[nom]=Test Produit" \
  -F "product_form[description]=Description test" \
  -F "product_form[prix]=99.99" \
  -F "product_form[type]=product" \
  -F "product_form[categorie]=Software"
```

Réponse attendue: 422 Unprocessable Entity avec message d'erreur

---

## ✅ Checklist de Passage

- [ ] Test 1 : Type valide → Créé ✅
- [ ] Test 2 : Type lowercase → Erreur ✅
- [ ] Test 3 : Type typo → Erreur ✅
- [ ] Test 4 : Catégorie invalide → Erreur ✅
- [ ] Test 5 : Type vide → Erreur ✅
- [ ] Test 6 : Catégorie vide → Erreur ✅
- [ ] Test 7 : Catégorie lowercase → Erreur ✅
- [ ] Test 8 : Tous types valides → 4 succès ✅
- [ ] Test 9 : Toutes catégories valides → 7 succès ✅
- [ ] Test 10 : Édition avec modification → Succès ✅
- [ ] Test 11 : Filter marketplace par type → Fonctionne ✅
- [ ] Test 12 : Filter marketplace par catégorie → Fonctionne ✅
- [ ] Test 13 : Filter combiné → Fonctionne ✅
- [ ] Test 14 : Dropdown renders → Visible ✅
- [ ] Test 15 : Message erreur HTML → Affiché ✅

---

## 🐛 Résolution de problèmes

### Problème : Déboguer une erreur de validation
```php
// Dans le contrôleur ProduitController::new()
// Ajouter après validation:
if ($violations->count() > 0) {
    foreach ($violations as $violation) {
        dump([
            'propertyPath' => $violation->getPropertyPath(),
            'message' => $violation->getMessage(),
            'invalidValue' => $violation->getInvalidValue(),
        ]);
    }
}
```

### Problème : Vérifier les constantes du formulaire
```php
// php bin/console
dump(ProduitType::TYPES);
dump(ProduitType::CATEGORIES);
```

### Problème : Vérifier l'entité
```php
// php bin/console
$metadata = $container->get('doctrine.orm.entity_manager')
    ->getMetadataFactory()
    ->getMetadataFor(Produit::class);
dump($metadata->getName());
```

---

**Date:** 6 février 2026  
**Environnement:** Symfony 8.0+, PHP 8.4+  
**Validation:** Côté serveur uniquement (Assert\Choice strict)
