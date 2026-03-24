# 📦 Gestion de Stock - Application Web

Système professionnel de gestion de stock en **PHP + MySQL + Tailwind CSS**.

## 🚀 Fonctionnalités

- ✅ Gestion complète des produits, familles et catégories
- ✅ Gestion des fournisseurs
- ✅ Mouvements de stock (entrées, sorties, ajustements)
- ✅ Factures et historique des ventes
- ✅ Sessions d'inventaire avec comparaison théorique/réelle
- ✅ Tableau de bord avec statistiques et graphiques
- ✅ Système d'authentification avec rôles
- ✅ Alertes stock faible et ruptures
- ✅ Codes-barres pour recherche rapide

## 📋 Configuration système requise

- **PHP**: 7.4 ou supérieur
- **MySQL**: 5.7 ou supérieur (8.0+ recommandé)
- **Serveur web**: Apache avec mod_rewrite
- **Espace disque**: 100 MB minimum
- **Navigateur**: Chrome, Firefox, Edge, Safari (récent)

## 💾 Installation

### 1. Télécharger l'application

```bash
cd C:\xampp\htdocs
git clone <repository-url> gest_stocks
cd gest_stocks
```

Ou extraire l'archive ZIP directement.

### 2. Créer la base de données

```bash
# Ouvrir MySQL
mysql -u root -p

# Exécuter le script SQL
use mysql;
source db/schema.sql;
```

Ou via phpMyAdmin:

1. Aller à http://localhost/phpmyadmin
2. Cliquer sur "Importer"
3. Sélectionner le fichier `db/schema.sql`
4. Cliquer sur "Exécuter"

### 3. Configurer la base de données

Éditer `config/database.php`:

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', ''); // Votre mot de passe
define('DB_NAME', 'gest_stocks');
```

### 4. Permissions des dossiers

Assurer que le dossier `uploads/` est accessible en écriture:

```bash
# Windows (Command Prompt en administrateur)
icacls "C:\xampp\htdocs\gest_stocks\uploads" /grant Everyone:F /T

# Ou via l'UI: Clic droit > Propriétés > Sécurité > Modifier permissions
```

### 5. Démarrer XAMPP

1. Ouvrir XAMPP Control Panel
2. Cliquer sur "Start" pour Apache et MySQL
3. Accéder à l'application: `http://localhost/gest_stocks`

## 🔐 Identifiants par défaut

- **Utilisateur**: `admin`
- **Mot de passe**: `Admin@123`

⚠️ **IMPORTANT**: Changer le mot de passe après la première connexion!

## 📁 Structure du projet

```
gest_stocks/
├── config/
│   ├── config.php              # Configuration générale
│   └── database.php            # Connexion BD
├── models/
│   ├── User.php               # Gestion utilisateurs
│   ├── Product.php            # Gestion produits
│   ├── StockMouvment.php      # Mouvements de stock
│   ├── Invoice.php            # Factures
│   ├── Supplier.php           # Fournisseurs
│   ├── Inventory.php          # Inventaires
│   ├── Dashboard.php          # Statistiques
│   ├── Category.php           # Catégories
│   └── ProductFamily.php      # Familles
├── controllers/               # Pages PHP principales
├── views/
│   └── components/
│       └── navbar.php         # Barre de navigation
├── public/
│   ├── css/
│   │   └── custom.css         # Styles personnalisés
│   ├── js/
│   │   └── main.js            # JavaScript utilitaire
│   └── images/                # Images et logos
├── helpers/
│   └── functions.php          # Fonctions utilitaires
├── uploads/                   # Images produits
├── db/
│   └── schema.sql            # Script de création BD
└── README.md                  # Ce fichier
```

## 🔧 Utilisation

### Page de connexion

Accédez à `http://localhost/gest_stocks/login.php`

### Tableau de bord

Visualisez les statistiques clés et les mouvements récents

### Gestion des produits

- Voir la liste des produits
- Ajouter/Modifier/Supprimer un produit
- Rechercher par SKU ou code-barres
- Voir les alertes stock faible

### Mouvements de stock

- Enregistrer entrées, sorties et ajustements
- Consulter l'historique
- Associer à un fournisseur

### Factures

- Créer une nouvelle facture
- Ajouter des produits à la facture
- Générer et imprimer
- Consulter l'historique

### Inventaire

- Créer une session d'inventaire
- Saisir quantités réelles
- Comparer avec stock théorique
- Valider les écarts

## 🔑 Rôles et permissions

### Administrateur

- ✅ Accès complet à toutes les fonctionnalités
- ✅ Gestion des utilisateurs
- ✅ Configuration système

### Gestionnaire

- ✅ Gestion des produits, stocks, mouvements
- ✅ Création de factures
- ✅ Sessions d'inventaire
- ❌ Gestion des utilisateurs

### Lecture seule

- ✅ Visualisation des données
- ❌ Création/Modification/Suppression

## 🖥️ Pages principales

| URL              | Description                      |
| ---------------- | -------------------------------- |
| `/index.php`     | Tableau de bord                  |
| `/products.php`  | Gestion des produits             |
| `/mouvments.php` | Mouvements de stock              |
| `/invoices.php`  | Factures                         |
| `/suppliers.php` | Fournisseurs                     |
| `/inventory.php` | Sessions d'inventaire            |
| `/users.php`     | Gestion des utilisateurs (Admin) |
| `/login.php`     | Connexion                        |

## 💡 Tips & Astuces

1. **Recherche rapide**: Utilisez Ctrl+F pour chercher un produit
2. **Export**: Les tableaux peuvent être exportés en CSV
3. **Codes-barres**: Chaque produit a un code unique pour recherche rapide
4. **Stock minimum**: Configurez les seuils minimums pour alertes
5. **Fournisseurs**: Associez les produits à des fournisseurs pour suivi

## 🐛 Dépannage

### Erreur de connexion BD

- Vérifier que MySQL est démarré
- Vérifier les identifiants dans `config/database.php`
- Vérifier que la base `gest_stocks` existe

### Fichiers ne s'uploadent pas

- Vérifier que le dossier `uploads/` existe
- Vérifier les permissions (voir section Installation)
- Vérifier la taille max du fichier (5MB par défaut)

### Erreur "Unauthorized"

- Vous n'avez pas les permissions pour cette action
- Contactez un administrateur

### Sessions qui expirent

- Timeout par défaut: 1 heure
- Modifier dans `config/config.php` (SESSION_TIMEOUT)

## 🔒 Sécurité

- ✅ Hashage des mots de passe (bcrypt)
- ✅ Protection CSRF sur les formulaires
- ✅ Requêtes préparées (PDO)
- ✅ Validation et échappement des données
- ✅ Sessions sécurisées

## 📝 Devs Notes

### Ajouter une nouvelle page

1. Créer `newpage.php` à la racine
2. Utiliser le template:

```php
<?php
require_once 'config/config.php';
require_once 'helpers/functions.php';
requireLogin(); // Vérifier auth

// Votre code ici
?>
<!DOCTYPE html>
<html>
<!-- Contenu HTML -->
</html>
```

### Ajouter un nouveau modèle

1. Créer `models/NewModel.php`
2. Implémenter les méthodes CRUD
3. L'utiliser dans vos pages

### Ajouter du CSS

Éditez `public/css/custom.css` ou utilisez Tailwind directement dans les templates

## 📞 Support

Pour les problèmes ou suggestions:

1. Vérifier la documentation
2. Consulter les logs d'erreur PHP
3. Vérifier les journaux MySQL

## 📄 Licence

Tous droits réservés © 2024

## 🎯 Prochaines évolutions

- [ ] API REST
- [ ] Application mobile
- [ ] Rapports PDF avancés
- [ ] Intégration e-commerce
- [ ] Notifications par email
- [ ] Module d'étiquettes code-barres

---

**Version**: 1.0.0  
**Dernière mise à jour**: 2024-02-17
