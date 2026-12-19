pipeline {
    agent { label 'build' }

    options {
        disableConcurrentBuilds()
        timestamps()
    }

    stages {
        stage('Validar agente') {
            steps {
                sh '''
                    set -Eeuo pipefail
                    export PATH=/opt/php/8.4/bin:/opt/node/24:$PATH
                    php --version && composer --version && node --version && npm --version
                    # Las pruebas usan SQLite en memoria (phpunit.xml).
                    php -m | grep -qi '^pdo_sqlite$' || { echo "El PHP del agente no tiene pdo_sqlite." >&2; exit 1; }
                '''
            }
        }

        // Primero los assets: las vistas usan @vite y las pruebas necesitan public/build/manifest.json.
        stage('Assets') {
            steps {
                sh '''
                    set -Eeuo pipefail
                    export PATH=/opt/node/24:$PATH
                    rm -rf public/build
                    npm ci --no-audit --no-fund
                    npm run build
                    test -f public/build/manifest.json
                    tar -C public/build -czf overshark-build.tar.gz .
                '''
            }
        }

        stage('Pruebas') {
            steps {
                sh '''
                    set -Eeuo pipefail
                    export PATH=/opt/php/8.4/bin:$PATH
                    cp .env.example .env
                    composer install --no-interaction --prefer-dist --no-progress
                    php artisan key:generate
                    php -d max_execution_time=0 -d memory_limit=1G artisan test
                '''
            }
        }

        stage('Desplegar produccion') {
            when { branch 'main' }
            steps {
                withCredentials([
                    sshUserPrivateKey(credentialsId: 'overshark-prod-ssh', keyFileVariable: 'SSH_KEY', usernameVariable: 'SSH_USER'),
                    string(credentialsId: 'overshark-prod-host', variable: 'SSH_HOST'),
                    string(credentialsId: 'overshark-prod-port', variable: 'SSH_PORT'),
                    string(credentialsId: 'overshark-prod-known-hosts', variable: 'KNOWN_HOSTS')
                ]) {
                    sh '''
                        set -Eeuo pipefail
                        install -m 700 -d "$HOME/.ssh"
                        KNOWN_HOSTS_FILE="$(mktemp)"
                        trap 'rm -f "$KNOWN_HOSTS_FILE"' EXIT
                        printf '%s\\n' "$KNOWN_HOSTS" > "$KNOWN_HOSTS_FILE"
                        chmod 600 "$KNOWN_HOSTS_FILE"

                        scp -i "$SSH_KEY" -P "$SSH_PORT" \
                          -o BatchMode=yes -o StrictHostKeyChecking=yes \
                          -o UserKnownHostsFile="$KNOWN_HOSTS_FILE" \
                          overshark-build.tar.gz \
                          "$SSH_USER@$SSH_HOST:/tmp/overshark-build-${GIT_COMMIT}.tar.gz"

                        ssh -i "$SSH_KEY" -p "$SSH_PORT" \
                          -o BatchMode=yes -o StrictHostKeyChecking=yes \
                          -o UserKnownHostsFile="$KNOWN_HOSTS_FILE" \
                          "$SSH_USER@$SSH_HOST" \
                          "sudo flock -w 1800 /var/lock/overshark-production.lock /usr/local/sbin/deploy-overshark '${GIT_COMMIT}' '/tmp/overshark-build-${GIT_COMMIT}.tar.gz'"
                    '''
                }
            }
        }
    }

    post {
        cleanup {
            // El agente comparte disco con otros proyectos: no dejar vendor ni node_modules.
            deleteDir()
        }
    }
}
