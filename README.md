# Lab Infra : plateforme web dockerisée, supervisée et sauvegardée

> Projet personnel d'administration systèmes : déploiement d'une application web PHP (framework MVC maison) dans des conteneurs Docker, supervision avec Prometheus et Grafana, sauvegardes automatisées avec restauration testée.

**Auteur** : Nour-Eddine MAIZA · DTS Infrastructure Digitale, option Systèmes et Réseaux
**Environnement** : VMware Workstation · Ubuntu Server LTS · Docker Engine · Windows 10 (hôte)

---

## Sommaire

1. [Présentation du projet](#1-présentation-du-projet)
2. [Architecture](#2-architecture)
3. [Prérequis et matériel](#3-prérequis-et-matériel)
4. [Structure du dépôt](#4-structure-du-dépôt)
5. [Partie 0 : Préparation de la machine virtuelle](#5-partie-0--préparation-de-la-machine-virtuelle)
6. [Partie 1 : Dockerisation de l'application](#6-partie-1--dockerisation-de-lapplication)
7. [Partie 2 : Supervision (Prometheus + Grafana)](#7-partie-2--supervision-prometheus--grafana)
8. [Partie 3 : Sauvegarde et restauration](#8-partie-3--sauvegarde-et-restauration)
9. [Partie 4 : Sécurisation de base](#9-partie-4--sécurisation-de-base)
10. [Partie 5 : Tests de validation](#10-partie-5--tests-de-validation)
11. [Résultats mesurés](#11-résultats-mesurés)
12. [Problèmes rencontrés et solutions](#12-problèmes-rencontrés-et-solutions)
13. [Évolutions prévues](#13-évolutions-prévues)
14. [Publier proprement sur GitHub](#14-publier-proprement-sur-github)
15. [Présenter le projet sur LinkedIn](#15-présenter-le-projet-sur-linkedin)

> **Comment utiliser ce document** : chaque partie suit le même schéma : *objectif, étapes, validation, preuves à capturer*. Cochez les cases au fur et à mesure et remplacez les zones `[À REMPLIR]` par vos vrais résultats. Un projet publié doit contenir uniquement ce que vous avez réellement fait et mesuré.

---

## 1. Présentation du projet

### Objectif
Montrer qu'une application web peut être déployée de façon **reproductible**, **surveillée** et **récupérable après incident**, avec uniquement des outils libres et sur un poste modeste (8 Go de RAM).

### Compétences démontrées
| Domaine | Compétences |
|---|---|
| Systèmes | Ubuntu Server, gestion des services, utilisateurs et permissions, cron |
| Conteneurs | Docker Engine, Docker Compose, Dockerfile, volumes, réseaux |
| Web | Nginx, PHP-FPM, MariaDB |
| Supervision | Prometheus, node_exporter, cAdvisor, Grafana, règles d'alerte |
| Sauvegarde | Bash, mariadb-dump, restic, rotation, test de restauration |
| Sécurité | SSH par clés, pare-feu UFW, séparation des secrets |
| Outils | Git, GitHub, documentation technique |

### Périmètre
- Application : mon framework PHP orienté MVC et la plateforme e-commerce associée.
- Aucune donnée réelle : la base ne contient que des données de test.

---

## 2. Architecture

```mermaid
flowchart LR
    U[Navigateur sur Windows] -->|HTTP 8080| N[Nginx]
    N -->|FastCGI 9000| P[PHP-FPM]
    P --> D[(MariaDB)]
    NE[node_exporter] --> PR[Prometheus]
    CA[cAdvisor] --> PR
    PR --> G[Grafana :3000]
    B[Script de sauvegarde + restic] -.->|dump SQL + fichiers| R[(Dépôt restic)]
    D -.-> B
```

### Services et ports
| Service | Image | Port hôte | Rôle |
|---|---|---|---|
| web | nginx | 8080 | Serveur web, reverse proxy vers PHP-FPM |
| php | php-fpm (image personnalisée) | aucun | Exécution de l'application |
| db | mariadb | aucun | Base de données |
| prometheus | prom/prometheus | 127.0.0.1:9090 | Collecte des métriques |
| node-exporter | prom/node-exporter | aucun | Métriques de la VM |
| cadvisor | cadvisor | aucun | Métriques des conteneurs |
| grafana | grafana/grafana-oss | 3000 | Tableaux de bord |

> Seuls Nginx et Grafana sont accessibles depuis l'extérieur de la VM. La base et Prometheus ne sont jamais exposés.

---

## 3. Prérequis et matériel

### Poste hôte (celui utilisé pour ce lab)
- Processeur Intel Core i5 2ᵉ génération, 8 Go de RAM, SSD
- Windows 10, VMware Workstation
- Virtualisation (VT-x) activée dans le BIOS

### Machine virtuelle
| Paramètre | Valeur |
|---|---|
| Système | Ubuntu Server LTS (sans interface graphique) |
| RAM | 3 Go |
| Processeurs | 2 cœurs |
| Disque | 30 Go, non pré-alloué, sur le SSD |
| Réseau | NAT (l'hôte joint la VM directement par son IP) |

### Logiciels sur Windows
- VMware Workstation
- Windows Terminal (client SSH intégré)
- VS Code avec l'extension **Remote - SSH**
- Git

> **Pourquoi pas Docker Desktop ?** Sur Windows, il ajoute une machine virtuelle cachée (WSL2 ou Hyper-V), qui entre en conflit avec VMware et pèse trop sur un ancien processeur. Ici, Docker Engine est installé directement dans la VM Ubuntu.

---

## 4. Structure du dépôt

```
lab-infra/
├── README.md
├── .gitignore
├── .env.example
├── docker-compose.yml
├── app/                      # code de l'application PHP (ou lien vers son dépôt)
│   └── public/index.php
├── docker/
│   ├── php/Dockerfile
│   └── nginx/default.conf
├── monitoring/
│   ├── prometheus/
│   │   ├── prometheus.yml
│   │   └── alert.rules.yml
│   └── grafana/
│       └── dashboards/       # exports JSON
├── backup/
│   ├── backup.sh
│   └── restore-test.md       # procédure et temps mesurés
└── docs/
    └── screenshots/          # captures d'écran
```

- [ ] Créer ce squelette dès le début, même vide : le dépôt reste lisible à chaque étape.

---

## 5. Partie 0 : Préparation de la machine virtuelle

### Objectif
Disposer d'un serveur Ubuntu propre, accessible en SSH, prêt à recevoir Docker.

### Étapes
1. **Créer la VM** dans VMware avec les paramètres de la section 3 (assistant « Custom », ISO d'Ubuntu Server LTS).
2. **Installer Ubuntu Server** :
   - langue anglaise (plus simple pour les messages d'erreur) et clavier adapté ;
   - activer **OpenSSH server** pendant l'installation ;
   - créer un utilisateur non-root, par exemple `admin` ;
   - ne pas installer de « snaps » proposés.
3. **Mettre à jour le système** :
   ```bash
   sudo apt update && sudo apt upgrade -y
   sudo apt install -y git curl ufw htop
   ```
4. **Relever l'adresse IP** :
   ```bash
   ip -4 a
   ```
5. **Se connecter depuis Windows** (PowerShell ou Windows Terminal) :
   ```powershell
   ssh admin@IP_DE_LA_VM
   ```
6. **Créer une clé SSH** sur Windows, puis la copier dans la VM :
   ```powershell
   ssh-keygen -t ed25519
   type $env:USERPROFILE\.ssh\id_ed25519.pub | ssh admin@IP_DE_LA_VM "mkdir -p ~/.ssh && chmod 700 ~/.ssh && cat >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys"
   ```
7. **Configurer VS Code Remote - SSH** pour éditer les fichiers de la VM comme s'ils étaient locaux.
8. **Fixer l'heure et le fuseau** (important pour les sauvegardes et les graphiques) :
   ```bash
   sudo timedatectl set-timezone Africa/Casablanca
   timedatectl
   ```
9. **Prendre un snapshot VMware** : `00-vm-propre`.

### Validation
- [ ] `ssh` fonctionne sans mot de passe
- [ ] `timedatectl` affiche la bonne heure
- [ ] `free -h` montre environ 3 Go de RAM

### Preuves à capturer
- Capture du résultat de `ip -4 a` et de `free -h` (masquer les informations sensibles)

---

## 6. Partie 1 : Dockerisation de l'application

### Objectif
Lancer toute la pile web avec une seule commande : `docker compose up -d`.

### 6.1 Installer Docker Engine

```bash
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker $USER
```

Se déconnecter puis se reconnecter, et vérifier :
```bash
docker version
docker compose version
docker run --rm hello-world
```
- [ ] `hello-world` répond en quelques secondes
- [ ] Snapshot : `01-docker-installe`

### 6.2 Récupérer le projet

```bash
sudo mkdir -p /opt/lab-infra && sudo chown $USER:$USER /opt/lab-infra
cd /opt/lab-infra
git init
mkdir -p app docker/php docker/nginx monitoring/prometheus monitoring/grafana/dashboards backup docs/screenshots
```
Placer le code PHP dans `app/`. Le point d'entrée doit être `app/public/index.php`. Si votre projet a une autre organisation, adaptez la directive `root` de Nginx.

### 6.3 Fichier `.env.example` (versionné) et `.env` (jamais versionné)

`.env.example` :
```env
DB_NAME=appdb
DB_USER=appuser
DB_PASSWORD=change_me
DB_ROOT_PASSWORD=change_me_too
GRAFANA_ADMIN_PASSWORD=change_me_three
```
```bash
cp .env.example .env
nano .env        # mettre de vrais mots de passe, longs et uniques
```
`.gitignore` :
```
.env
*.sql
*.log
/backups/
```

### 6.4 Image PHP : `docker/php/Dockerfile`

Adapter la version de PHP à celle de votre projet.
```dockerfile
FROM php:8.3-fpm-alpine
RUN docker-php-ext-install pdo pdo_mysql mysqli
WORKDIR /var/www/html
```

### 6.5 Configuration Nginx : `docker/nginx/default.conf`

```nginx
server {
    listen 80;
    server_name _;
    root /var/www/html/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass php:9000;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
```

### 6.6 Fichier `docker-compose.yml`

Les versions des images sont épinglées pour que le lab reste reproductible. Vérifiez la dernière version stable de chacune avant de commencer et mettez-la à la place des tags indiqués si nécessaire.

```yaml
services:
  web:
    image: nginx:1.27-alpine
    container_name: lab-web
    ports:
      - "8080:80"
    volumes:
      - ./app:/var/www/html:ro
      - ./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:ro
    depends_on:
      - php
    restart: unless-stopped

  php:
    build: ./docker/php
    container_name: lab-php
    volumes:
      - ./app:/var/www/html
    environment:
      DB_HOST: db
      DB_NAME: ${DB_NAME}
      DB_USER: ${DB_USER}
      DB_PASSWORD: ${DB_PASSWORD}
    depends_on:
      - db
    restart: unless-stopped

  db:
    image: mariadb:11
    container_name: lab-db
    environment:
      MARIADB_ROOT_PASSWORD: ${DB_ROOT_PASSWORD}
      MARIADB_DATABASE: ${DB_NAME}
      MARIADB_USER: ${DB_USER}
      MARIADB_PASSWORD: ${DB_PASSWORD}
    volumes:
      - db_data:/var/lib/mysql
    restart: unless-stopped

volumes:
  db_data:
```

### 6.7 Lancer et tester

```bash
docker compose config        # vérifie la syntaxe
docker compose up -d --build
docker compose ps
docker compose logs -f web php db    # Ctrl+C pour quitter
```
Depuis Windows, ouvrir `http://IP_DE_LA_VM:8080`.

### 6.8 Importer les données de test

```bash
docker compose exec -T db mariadb -u root -p"$(grep DB_ROOT_PASSWORD .env | cut -d= -f2)" appdb < schema.sql
```
(Adaptez le nom de la base et le fichier SQL de votre projet.)

### 6.9 Vérifier la persistance
```bash
docker compose down        # sans -v : les volumes sont conservés
docker compose up -d
```
- [ ] Les données sont toujours présentes après le redémarrage

### Validation
- [ ] Les 3 conteneurs sont en état `running`
- [ ] La page d'accueil et une page avec accès à la base fonctionnent
- [ ] Les données persistent après `down` puis `up`
- [ ] Snapshot : `02-app-dockerisee`
- [ ] `git commit` : « Dockerisation de l'application »

### Preuves à capturer
- `docker compose ps`
- L'application dans le navigateur
- Un extrait de `docker compose logs`

---

## 7. Partie 2 : Supervision (Prometheus + Grafana)

### Objectif
Voir en temps réel l'état de la VM et des conteneurs, et être alerté en cas de problème.

### 7.1 Ajouter les services au `docker-compose.yml`

À placer dans la section `services:` :
```yaml
  prometheus:
    image: prom/prometheus:latest
    container_name: lab-prometheus
    command:
      - --config.file=/etc/prometheus/prometheus.yml
      - --storage.tsdb.retention.time=7d
    ports:
      - "127.0.0.1:9090:9090"
    volumes:
      - ./monitoring/prometheus/prometheus.yml:/etc/prometheus/prometheus.yml:ro
      - ./monitoring/prometheus/alert.rules.yml:/etc/prometheus/alert.rules.yml:ro
      - prom_data:/prometheus
    restart: unless-stopped

  node-exporter:
    image: prom/node-exporter:latest
    container_name: lab-node-exporter
    command:
      - --path.rootfs=/host
    pid: host
    volumes:
      - /:/host:ro,rslave
    restart: unless-stopped

  cadvisor:
    image: gcr.io/cadvisor/cadvisor:latest
    container_name: lab-cadvisor
    volumes:
      - /:/rootfs:ro
      - /var/run:/var/run:ro
      - /sys:/sys:ro
      - /var/lib/docker/:/var/lib/docker:ro
    restart: unless-stopped

  grafana:
    image: grafana/grafana-oss:latest
    container_name: lab-grafana
    ports:
      - "3000:3000"
    environment:
      GF_SECURITY_ADMIN_PASSWORD: ${GRAFANA_ADMIN_PASSWORD}
    volumes:
      - grafana_data:/var/lib/grafana
    depends_on:
      - prometheus
    restart: unless-stopped
```
Et dans la section `volumes:` :
```yaml
  prom_data:
  grafana_data:
```
> Pour la reproductibilité, remplacez `latest` par le numéro de version réellement utilisé une fois le lab validé.

### 7.2 Configuration de Prometheus : `monitoring/prometheus/prometheus.yml`

```yaml
global:
  scrape_interval: 30s
  evaluation_interval: 30s

rule_files:
  - /etc/prometheus/alert.rules.yml

scrape_configs:
  - job_name: prometheus
    static_configs:
      - targets: ["localhost:9090"]

  - job_name: node
    static_configs:
      - targets: ["node-exporter:9100"]

  - job_name: cadvisor
    static_configs:
      - targets: ["cadvisor:8080"]
```
Un intervalle de 30 secondes réduit la charge sur un poste modeste.

### 7.3 Règles d'alerte : `monitoring/prometheus/alert.rules.yml`

```yaml
groups:
  - name: lab-alerts
    rules:
      - alert: TargetDown
        expr: up == 0
        for: 1m
        labels:
          severity: critical
        annotations:
          summary: "Cible {{ $labels.job }} indisponible"

      - alert: DiskAlmostFull
        expr: (node_filesystem_avail_bytes{mountpoint="/",fstype!="tmpfs"} / node_filesystem_size_bytes{mountpoint="/",fstype!="tmpfs"}) * 100 < 20
        for: 2m
        labels:
          severity: warning
        annotations:
          summary: "Moins de 20 % d'espace disque libre"

      - alert: HighMemoryUsage
        expr: (1 - node_memory_MemAvailable_bytes / node_memory_MemTotal_bytes) * 100 > 85
        for: 5m
        labels:
          severity: warning
        annotations:
          summary: "Mémoire utilisée à plus de 85 %"

      - alert: HighCpuUsage
        expr: 100 - (avg(rate(node_cpu_seconds_total{mode="idle"}[2m])) * 100) > 85
        for: 5m
        labels:
          severity: warning
        annotations:
          summary: "CPU utilisé à plus de 85 %"
```

### 7.4 Démarrer et vérifier

```bash
docker compose up -d
docker compose ps
```
- Prometheus (via tunnel SSH, car lié à 127.0.0.1) : `ssh -L 9090:localhost:9090 admin@IP_DE_LA_VM`, puis `http://localhost:9090/targets`
- [ ] Les 3 cibles (`prometheus`, `node`, `cadvisor`) sont **UP**
- Onglet **Alerts** : les 4 règles apparaissent

### 7.5 Configurer Grafana

1. Ouvrir `http://IP_DE_LA_VM:3000` (utilisateur `admin`, mot de passe du `.env`).
2. **Connections > Data sources > Prometheus**, URL : `http://prometheus:9090`, puis *Save & test*.
3. **Dashboards > Import** : importer le tableau « Node Exporter Full » (ID **1860** sur grafana.com/dashboards) et un tableau cAdvisor / Docker de la bibliothèque.
4. Créer un **tableau personnalisé** « Lab Overview » avec les panneaux : CPU, RAM, disque, état des conteneurs, nombre de requêtes si disponible.
5. **Exporter en JSON** et enregistrer dans `monitoring/grafana/dashboards/lab-overview.json`.

### 7.6 Déclencher une alerte volontairement

```bash
docker compose stop php
```
- [ ] L'alerte `TargetDown` ou l'indicateur du conteneur passe au rouge
- [ ] `docker compose start php` : retour à la normale
- Noter le délai de détection dans la section Résultats.

### Validation
- [ ] Les métriques CPU, RAM, disque et conteneurs s'affichent
- [ ] Une panne simulée est visible dans Grafana
- [ ] Le tableau de bord est exporté dans le dépôt
- [ ] Snapshot : `03-supervision`
- [ ] `git commit` : « Ajout de la supervision »

### Preuves à capturer
- La page Targets de Prometheus
- Le tableau de bord Grafana en fonctionnement normal
- Le tableau de bord pendant la panne simulée

---

## 8. Partie 3 : Sauvegarde et restauration

### Objectif
Sauvegarder la base et les fichiers automatiquement, puis **prouver** qu'on sait restaurer.

> Une sauvegarde jamais restaurée n'est pas une sauvegarde. Cette partie est la plus importante du projet.

### 8.1 Installer restic et initialiser le dépôt

```bash
sudo apt install -y restic
sudo mkdir -p /srv/backups/restic /etc/restic
sudo chown -R $USER:$USER /srv/backups
openssl rand -base64 32 | sudo tee /etc/restic/password > /dev/null
sudo chmod 600 /etc/restic/password
sudo chown $USER:$USER /etc/restic/password
export RESTIC_REPOSITORY=/srv/backups/restic
export RESTIC_PASSWORD_FILE=/etc/restic/password
restic init
```
> **Important** : conservez une copie du fichier `/etc/restic/password` dans un endroit sûr, hors de la VM. Sans lui, les sauvegardes sont illisibles.

### 8.2 Script `backup/backup.sh`

```bash
#!/usr/bin/env bash
set -euo pipefail

PROJECT_DIR="/opt/lab-infra"
export RESTIC_REPOSITORY="/srv/backups/restic"
export RESTIC_PASSWORD_FILE="/etc/restic/password"

# Variables du projet (mots de passe)
set -a
source "$PROJECT_DIR/.env"
set +a

STAMP="$(date +%F_%H%M)"
DUMP_DIR="$(mktemp -d /tmp/dump_${STAMP}_XXXX)"
trap 'rm -rf "$DUMP_DIR"' EXIT

echo "[$(date '+%F %T')] Début de la sauvegarde"

# 1. Export de la base (cohérent, sans verrouiller les tables)
docker compose -f "$PROJECT_DIR/docker-compose.yml" exec -T \
  -e MYSQL_PWD="$DB_ROOT_PASSWORD" db \
  mariadb-dump -u root --single-transaction --all-databases > "$DUMP_DIR/all-databases.sql"

# 2. Sauvegarde chiffrée et dédupliquée
restic backup "$DUMP_DIR" \
  "$PROJECT_DIR/app" "$PROJECT_DIR/docker" "$PROJECT_DIR/monitoring" \
  --tag lab

# 3. Rotation : 7 journaliers, 4 hebdomadaires
restic forget --tag lab --keep-daily 7 --keep-weekly 4 --prune

# 4. Vérification d'intégrité
restic check

echo "[$(date '+%F %T')] Sauvegarde terminée avec succès"
```
```bash
chmod +x backup/backup.sh
./backup/backup.sh
restic snapshots
```

### 8.3 Planification avec cron

```bash
crontab -e
```
Ajouter :
```
0 2 * * * /opt/lab-infra/backup/backup.sh >> /var/log/lab-backup.log 2>&1
```
```bash
sudo touch /var/log/lab-backup.log && sudo chown $USER /var/log/lab-backup.log
```
> Si la VM est éteinte à 2h, la tâche ne se lance pas. Pour un lab, choisissez une heure où la VM tourne, ou lancez la sauvegarde manuellement.

### 8.4 Copie hors de la VM (règle 3-2-1)

Copier le dépôt vers Windows, par exemple avec `scp` ou `rsync` depuis Windows :
```powershell
scp -r admin@IP_DE_LA_VM:/srv/backups/restic C:\lab-backups\
```
- [ ] Une copie des sauvegardes existe en dehors de la VM

### 8.5 Test de restauration complet (à documenter)

1. **Noter l'état initial** : nombre de lignes d'une table, par exemple `SELECT COUNT(*) FROM ...`.
2. **Lancer une sauvegarde** manuelle.
3. **Simuler le désastre** :
   ```bash
   docker compose down -v      # supprime aussi les volumes (la base)
   ```
4. **Chronométrer la restauration** :
   ```bash
   time (
     export RESTIC_REPOSITORY=/srv/backups/restic RESTIC_PASSWORD_FILE=/etc/restic/password
     restic restore latest --tag lab --target /tmp/restore
     docker compose up -d db
     sleep 15
     set -a; source .env; set +a
     cat /tmp/restore/tmp/dump_*/all-databases.sql | docker compose exec -T -e MYSQL_PWD="$DB_ROOT_PASSWORD" db mariadb -u root
     docker compose up -d
   )
   ```
   (Le chemin exact du fichier SQL dans `/tmp/restore` dépend du nom du dossier temporaire : vérifiez avec `find /tmp/restore -name "*.sql"`.)
5. **Vérifier** : mêmes données qu'à l'étape 1, application fonctionnelle.
6. **Documenter** dans `backup/restore-test.md` : date, étapes, durée, résultat, anomalies.

### Validation
- [ ] `restic snapshots` liste plusieurs sauvegardes
- [ ] `restic check` ne signale aucune erreur
- [ ] La restauration complète a réussi et son temps est noté
- [ ] La tâche cron s'exécute (vérifier `/var/log/lab-backup.log`)
- [ ] Snapshot : `04-sauvegarde`
- [ ] `git commit` : « Sauvegarde et restauration testée »

### Preuves à capturer
- `restic snapshots`
- La sortie de `time` pour la restauration
- L'application fonctionnelle après restauration

---

## 9. Partie 4 : Sécurisation de base

### Objectif
Appliquer les réflexes de sécurité minimaux d'un administrateur.

### Étapes

1. **Désactiver la connexion SSH par mot de passe** (après avoir vérifié que la clé fonctionne !) :
   ```bash
   sudo nano /etc/ssh/sshd_config
   ```
   ```
   PasswordAuthentication no
   PermitRootLogin no
   ```
   ```bash
   sudo systemctl restart ssh
   ```
   Tester dans un **second terminal** avant de fermer le premier.

2. **Pare-feu UFW** :
   ```bash
   sudo ufw default deny incoming
   sudo ufw default allow outgoing
   sudo ufw allow 22/tcp
   sudo ufw allow 8080/tcp
   sudo ufw allow 3000/tcp
   sudo ufw enable
   sudo ufw status verbose
   ```
   > Docker modifie lui-même les règles iptables : les ports publiés par Docker peuvent contourner UFW. C'est pourquoi la base et Prometheus ne sont pas publiés (ou liés à 127.0.0.1).

3. **Fail2ban** (optionnel) :
   ```bash
   sudo apt install -y fail2ban
   sudo systemctl enable --now fail2ban
   sudo fail2ban-client status sshd
   ```

4. **Mises à jour automatiques de sécurité** :
   ```bash
   sudo apt install -y unattended-upgrades
   sudo dpkg-reconfigure -plow unattended-upgrades
   ```

5. **Secrets** : aucun mot de passe dans le dépôt Git (vérifier avec `git log -p | grep -i password`).

### Validation
- [ ] Connexion SSH par mot de passe refusée
- [ ] `ufw status` montre uniquement les ports nécessaires
- [ ] Prometheus et MariaDB ne sont pas joignables depuis Windows
- [ ] Snapshot : `05-securise`

---

## 10. Partie 5 : Tests de validation

Tableau de recette à remplir avant de publier :

| # | Test | Résultat attendu | Résultat obtenu | OK |
|---|---|---|---|---|
| 1 | `docker compose up -d` sur la VM propre | Tous les services démarrent | `[À REMPLIR]` | ☐ |
| 2 | Accès à l'application depuis Windows | Page affichée | `[À REMPLIR]` | ☐ |
| 3 | Redémarrage de la VM | Services relancés automatiquement | `[À REMPLIR]` | ☐ |
| 4 | Arrêt du conteneur PHP | Alerte visible dans Grafana/Prometheus | `[À REMPLIR]` | ☐ |
| 5 | Sauvegarde manuelle | Snapshot restic créé | `[À REMPLIR]` | ☐ |
| 6 | Restauration après suppression des volumes | Données identiques | `[À REMPLIR]` | ☐ |
| 7 | Connexion SSH par mot de passe | Refusée | `[À REMPLIR]` | ☐ |
| 8 | Cloner le dépôt sur une autre machine et relancer | Reproductible avec le README | `[À REMPLIR]` | ☐ |

---

## 11. Résultats mesurés

À remplir avec vos vraies mesures. Ne mettez que des chiffres que vous avez relevés.

| Indicateur | Valeur |
|---|---|
| RAM utilisée par la VM au repos (stack complète) | `[À REMPLIR]` |
| Temps de démarrage de la stack (`up -d`) | `[À REMPLIR]` |
| Taille d'une sauvegarde complète | `[À REMPLIR]` |
| Durée de la sauvegarde | `[À REMPLIR]` |
| **Durée de restauration complète** | `[À REMPLIR]` |
| Délai de détection d'une panne dans Grafana | `[À REMPLIR]` |

---

## 12. Problèmes rencontrés et solutions

Cette section montre votre capacité à diagnostiquer, ce que les recruteurs recherchent. Notez chaque problème réel, par exemple :

| Problème | Cause | Solution |
|---|---|---|
| `[À REMPLIR]` | `[À REMPLIR]` | `[À REMPLIR]` |

Exemples de pistes à surveiller : droits sur les volumes, ordre de démarrage de la base, chemin du fichier de restauration, ports déjà utilisés, mémoire insuffisante.

---

## 13. Évolutions prévues

- [ ] Réécrire le script de sauvegarde en **Python** avec notification (e-mail ou Telegram) en cas d'échec
- [ ] Automatiser l'installation de la VM avec **Ansible**
- [ ] Ajouter **Alertmanager** pour envoyer les alertes par notification
- [ ] Ajouter un proxy HTTPS avec certificat (Caddy ou Traefik)
- [ ] Déployer la même stack sur un VPS
- [ ] Ajouter une intégration continue avec GitHub Actions (vérification de la syntaxe `docker compose config`)

---

## 14. Publier proprement sur GitHub

### Avant le premier push
- [ ] `.env` est dans `.gitignore` et n'a jamais été commité
- [ ] Aucun fichier `.sql` contenant des données réelles
- [ ] `.env.example` contient seulement de fausses valeurs
- [ ] Les captures d'écran ne montrent ni mot de passe ni information personnelle
- [ ] Les `[À REMPLIR]` sont tous remplacés ou supprimés

### Commandes
```bash
git add .
git status          # relire attentivement la liste
git commit -m "Lab infra : Docker, supervision, sauvegarde"
git branch -M main
git remote add origin https://github.com/nooreddinemaiza/lab-infra.git
git push -u origin main
```

### Soigner le dépôt
- Nom du dépôt : `lab-infra` ou `docker-monitoring-backup-lab`
- Description courte : « Infrastructure web PHP dockerisée, supervisée (Prometheus/Grafana) et sauvegardée (restic), testée sur une VM Ubuntu »
- Topics : `docker`, `docker-compose`, `prometheus`, `grafana`, `nginx`, `php`, `mariadb`, `restic`, `linux`, `devops`, `sysadmin`
- **Épingler** le dépôt sur votre profil GitHub
- Faire des commits réguliers avec des messages clairs : un historique progressif montre un vrai travail

---

## 15. Présenter le projet sur LinkedIn

### Section « Projets » du profil

**Titre** : Lab Infra : plateforme web dockerisée, supervisée et sauvegardée

**Description** (à adapter avec vos vrais résultats) :
> Déploiement d'une application web PHP/MariaDB avec Docker Compose sur Ubuntu Server (VMware). Mise en place de la supervision avec Prometheus, node_exporter, cAdvisor et Grafana (alertes CPU, RAM, disque, disponibilité des services). Sauvegardes automatisées avec Bash et restic (chiffrées, avec rotation) et test de restauration complète chronométré. Sécurisation de base : SSH par clés, pare-feu UFW, secrets hors dépôt. Documentation complète et reproductible sur GitHub.

**Lien** : l'adresse du dépôt GitHub.

### Compétences à ajouter au profil
Docker · Docker Compose · Linux (Ubuntu Server) · Nginx · MariaDB · Prometheus · Grafana · Supervision · Sauvegarde et restauration · Bash · Git · Sécurité des systèmes

### Publication de lancement (modèle)

> J'ai terminé un projet d'administration systèmes que je voulais faire depuis longtemps : une plateforme web PHP déployée avec Docker, supervisée avec Prometheus et Grafana, et sauvegardée avec restic.
>
> Ce que j'en retiens :
> • Une sauvegarde n'a de valeur que si on a testé la restauration (la mienne a pris `[durée]`).
> • La supervision m'a permis de détecter une panne simulée en `[durée]`.
> • Tout tourne sur un vieux PC avec 8 Go de RAM : l'infrastructure n'a pas besoin de gros moyens pour être bien pensée.
>
> Le code, le schéma d'architecture et la procédure complète sont sur GitHub : `[lien]`
>
> Je cherche mon premier poste en administration systèmes et réseaux. Vos retours sont les bienvenus.
>
> #Linux #Docker #DevOps #SysAdmin #Prometheus #Grafana

### Série de publications possibles
1. Lancement du projet et architecture (schéma)
2. « Ce que j'ai appris en dockerisant mon propre framework PHP »
3. « Comment j'ai supervisé mon lab avec Grafana » (capture du tableau de bord)
4. « J'ai supprimé ma base volontairement : voici comment j'ai tout restauré en `[durée]` » (c'est la publication qui marque le plus)

---

## Licence

Projet à but pédagogique. Code et documentation sous licence MIT (à ajouter via un fichier `LICENSE` si vous le souhaitez).
