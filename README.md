# TP10 · Authentification et autorisation avec Laravel Sanctum

## Tests dans Postman

### Inscription · 201 Created

La requête `POST /api/auth/register` crée le compte et renvoie un premier jeton Bearer.

![Inscription réussie dans Postman](screenshots/inscription.png)

### Connexion · 200 OK

La requête `POST /api/auth/login` identifie l’appareil avec `device_name`. Le serveur délivre un nouveau jeton pour cet appareil.

![Connexion réussie dans Postman](screenshots/connexion.png)

### Catalogue public

[GET /api/categories](screenshots/categories.png) 


![Liste publique des catégories](screenshots/categories.png)

[GET /api/products](screenshots/produits.png) 

![Première page du catalogue](screenshots/produits.png)

### Routes protégées · 401 Unauthorized

| GET /api/clients | GET /api/orders |
| --- | --- |
| ![Clients sans jeton](screenshots/clients.png) | ![Commandes sans jeton](screenshots/commandes.png) |
| Accès réservé aux administrateurs. | Un utilisateur connecté voit ses commandes. Un administrateur peut toutes les consulter. |


