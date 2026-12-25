# TP10 · Authentification et autorisation avec Laravel Sanctum

Extension du [TP9](https://github.com/ilhamayouchi/Tp9Backend/tree/main) avec Laravel 10 et Sanctum 3. Les transactions de commande, le calcul des montants et le contrôle du stock sont conservés.

## Installation locale

Prévoir PHP 8.3+, Composer, PDO MySQL, MySQL ou MariaDB et PDO SQLite pour les tests. Créer une base vide nommée `tp10backend`. Dans PowerShell, depuis la racine du projet, exécuter les commandes suivantes.

```powershell
Remove-Item Env:COMPOSER -ErrorAction SilentlyContinue
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Renseigner les paramètres DB dans `.env` avant de continuer. La migration Sanctum et sa configuration sont déjà publiées.

```powershell
php artisan migrate --seed
php artisan test
php artisan serve --no-reload
```

## Vérification avec Postman et curl

Importer la [collection Postman](postman/Ecommerce-API.postman_collection.json) puis lancer les 13 requêtes dans l’ordre sur une base de démonstration initialisée. La collection génère un compte, mémorise le jeton puis vérifie sa révocation. La commande consomme une unité du produit 1. Exemple Bash avec jq pour un compte déjà inscrit.

```bash
api=http://127.0.0.1:8000/api
read -r -p "E-mail : " email
read -rs -p "Mot de passe : " password
token=$(jq -n --arg email "$email" --arg password "$password" '{email:$email,password:$password,device_name:"curl"}' | curl -fsS "$api/auth/login" -H 'Content-Type: application/json' -d @- | jq -er .access_token)
curl -i "$api/auth/me" -H "Authorization: Bearer $token"
curl -i -X POST "$api/auth/logout" -H "Authorization: Bearer $token"
unset password token
```

## Droits sous /api

| Routes | Accès |
| --- | --- |
| POST auth/register et auth/login | Public, 5 tentatives par minute et par adresse IP pour chaque route |
| GET auth/me et POST auth/logout | Jeton Bearer valide |
| GET products et categories, liste et détail | Public |
| POST, PUT, PATCH et DELETE sur products et categories | ADMIN avec admin:write |
| Toutes les routes clients | ADMIN avec admin:write |
| GET orders et orders/{order} | order:view, propriétaire ou ADMIN |
| POST orders | USER ou ADMIN avec order:create |
| PUT orders/{order} | ADMIN avec order:update, champ status |

L’inscription crée un client et lui associe un compte USER. Une adresse déjà présente dans clients est refusée pour éviter de rattacher une fiche existante sans vérification. Le serveur utilise `users.client_id` pour limiter les commandes. Un administrateur doit fournir le client_id à la création.

Après inscription d’un compte de démonstration, lancer `php artisan tinker` et adapter l’adresse ci-dessous. Se reconnecter ensuite pour obtenir les capacités ADMIN.

```php
$user = App\Models\User::whereEmail('admin@example.test')->firstOrFail();
$user->roles()->syncWithoutDetaching([App\Models\Role::whereName('ADMIN')->firstOrFail()->id]);
$user->tokens()->delete();
```

La Gate `admin-only` protège les clients et les écritures sur les catégories. Les policies contrôlent les produits et les commandes. Un jeton absent, invalide ou révoqué entraîne un 401. Des droits insuffisants entraînent un 403. Les validations renvoient 422 et la limitation de débit 429.

## Configuration et limites

Cette API utilise exclusivement des jetons personnels, valables 1 440 minutes par défaut. Le mode SPA à cookies est désactivé. Configurer FRONTEND_URL pour CORS. Garder .env hors de Git. Pour un déploiement, imposer HTTPS au serveur web, désactiver APP_DEBUG et utiliser `php artisan config:cache`. Le projet conserve Laravel 10 pour cet exercice. Composer a signalé des vulnérabilités. Exécuter `composer audit` et mettre à niveau les dépendances avant tout usage en production.

## Tests dans Postman

### Inscription · 201 Created

La requête `POST /api/auth/register` crée le compte et renvoie un premier jeton Bearer.

![Inscription réussie dans Postman](screenshots/inscription.png)

### Connexion · 200 OK

La requête `POST /api/auth/login` identifie l’appareil avec `device_name`. Le serveur délivre un nouveau jeton pour cet appareil.

![Connexion réussie dans Postman](screenshots/connexion.png)

> Ces captures originales contiennent les identifiants et les jetons du compte de démonstration local. Ne pas les réutiliser ni diffuser les captures publiquement.

## Vérification des accès dans Chrome

Les deux routes du catalogue restent publiques, comme dans le Lab 9. Pour les deux autres requêtes, Chrome ne transmet aucun jeton Bearer. Le serveur répond donc `Unauthenticated.` avant de vérifier le rôle du compte.

### Catalogue public

[GET /api/categories](screenshots/categories.png) renvoie les trois catégories avec le nombre de produits associés.

![Liste publique des catégories](screenshots/categories.png)

[GET /api/products](screenshots/produits.png) affiche 15 produits sur 16 en première page.

![Première page du catalogue](screenshots/produits.png)

### Routes protégées · 401 Unauthorized

| GET /api/clients | GET /api/orders |
| --- | --- |
| ![Clients sans jeton](screenshots/clients.png) | ![Commandes sans jeton](screenshots/commandes.png) |
| Accès réservé aux administrateurs. | Un utilisateur connecté voit ses commandes. Un administrateur peut toutes les consulter. |

## Tests complémentaires de l’API

Les tests PHPUnit utilisent SQLite en mémoire. GitHub Actions les relance sur PHP 8.3. Les huit captures Chrome ci-dessous montrent les réponses HTTP de Laravel avec MariaDB, mises en page par le script du TP9 adapté. Les secrets sont masqués dans ces huit captures automatisées. Pour reproduire les captures sur une base locale jetable initialisée, lancer `python scripts/capture_api.py --confirm-demo` avec le serveur actif et ajouter `--browser` suivi du chemin de Chrome si nécessaire.

### Profil sans jeton · 401

![01-anonyme](screenshots/01-anonyme.png)

[Réponse JSON](screenshots/01-anonyme.json)

### Création du compte · 201

![02-inscription](screenshots/02-inscription.png)

[Réponse JSON](screenshots/02-inscription.json)

### Connexion par appareil · 200

![03-connexion](screenshots/03-connexion.png)

[Réponse JSON](screenshots/03-connexion.json)

### Profil et rôle USER · 200

![04-profil](screenshots/04-profil.png)

[Réponse JSON](screenshots/04-profil.json)

### Création de produit refusée au rôle USER · 403

![05-interdit](screenshots/05-interdit.png)

[Réponse JSON](screenshots/05-interdit.json)

### Commande du client connecté · 201

![06-commande](screenshots/06-commande.png)

[Réponse JSON](screenshots/06-commande.json)

### Déconnexion · 200

![07-deconnexion](screenshots/07-deconnexion.png)

[Réponse JSON](screenshots/07-deconnexion.json)

### Jeton révoqué · 401

![08-revocation](screenshots/08-revocation.png)

[Réponse JSON](screenshots/08-revocation.json)
