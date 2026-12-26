#!/bin/bash
# docker compose de Ingeriar con sus claves (E-56). Por ejemplo:
#   docker/orden.sh ps
#   docker/orden.sh logs --tail 50 tareas
#   docker/orden.sh --profile tunel up -d
source "$(dirname "$0")/comun.sh"
dc "$@"
