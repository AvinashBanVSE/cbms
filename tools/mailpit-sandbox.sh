#!/usr/bin/env bash

set -Eeuo pipefail

container='cbms-mailpit'
state_dir="${CBMS_MAILPIT_STATE_DIR:-/tmp/cbms-mailpit-sandbox}"
cert_file="$state_dir/server.crt"
key_file="$state_dir/server.key"
action="${1:-status}"

require_tools() {
    command -v docker >/dev/null || { echo 'Docker is required.' >&2; exit 2; }
    command -v openssl >/dev/null || { echo 'OpenSSL is required.' >&2; exit 2; }
    command -v curl >/dev/null || { echo 'curl is required.' >&2; exit 2; }
}

running() {
    [[ "$(docker inspect --format '{{.State.Running}}' "$container" 2>/dev/null || true)" == true ]]
}

ensure_certificate() {
    mkdir -p -- "$state_dir"
    if [[ ! -s $cert_file || ! -s $key_file ]]; then
        openssl req -x509 -newkey rsa:2048 -nodes -days 1 \
            -keyout "$key_file" -out "$cert_file" \
            -subj '/CN=localhost' \
            -addext 'subjectAltName=DNS:localhost,IP:127.0.0.1' >/dev/null 2>&1
        chmod 600 -- "$key_file"
    fi
}

verify() {
    curl --fail --silent http://127.0.0.1:8025/readyz >/dev/null
    openssl s_client -starttls smtp -connect 127.0.0.1:1025 -servername localhost \
        -CAfile "$cert_file" </dev/null 2>&1 | grep -q 'Verify return code: 0 (ok)'
    printf 'Mailpit sandbox is healthy.\nWeb UI: http://127.0.0.1:8025\nSMTP: 127.0.0.1:1025 (STARTTLS required)\n'
}

start() {
    ensure_certificate
    if docker inspect "$container" >/dev/null 2>&1; then
        if ! running; then
            docker start "$container" >/dev/null
        fi
    else
        docker run -d --name "$container" \
            -p 127.0.0.1:1025:1025 \
            -p 127.0.0.1:8025:8025 \
            -v "$cert_file:/run/mailpit/server.crt:ro" \
            -v "$key_file:/run/mailpit/server.key:ro" \
            axllent/mailpit:latest \
            --listen=0.0.0.0:8025 \
            --smtp=0.0.0.0:1025 \
            --smtp-tls-cert=/run/mailpit/server.crt \
            --smtp-tls-key=/run/mailpit/server.key \
            --smtp-require-starttls=true \
            --smtp-auth-accept-any=true \
            --smtp-disable-rdns=true \
            --smtp-relay-all=false \
            --allowed-hosts=127.0.0.1,localhost \
            --block-remote-css-and-fonts=true \
            --hide-delete-all-button=true \
            --disable-version-check=true >/dev/null
    fi
    for _ in {1..20}; do
        if curl --fail --silent http://127.0.0.1:8025/readyz >/dev/null; then
            verify
            exit 0
        fi
        sleep 1
    done
    echo 'Mailpit did not become ready.' >&2
    docker logs --tail 40 "$container" >&2
    exit 1
}

require_tools
case "$action" in
    start) start ;;
    verify) verify ;;
    stop)
        if running; then docker stop "$container" >/dev/null; fi
        echo 'Mailpit sandbox stopped.'
        ;;
    status)
        docker inspect --format 'status={{.State.Status}} ports={{json .NetworkSettings.Ports}}' "$container" 2>/dev/null \
            || echo 'Mailpit sandbox is not created.'
        ;;
    *)
        echo "Usage: $0 {start|verify|stop|status}" >&2
        exit 2
        ;;
esac
