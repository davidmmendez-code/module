# SEO Analyzer – imagen lista para publicar en cualquier servicio que ejecute Docker.
# Build:  docker build -t seo-analyzer .
# Run:    docker run -p 8080:8080 -e SEO_PASSWORD='tu-clave-larga' -v seo-data:/data seo-analyzer
FROM php:8.3-cli

WORKDIR /app
COPY . /app

ENV PORT=8080 \
    SEO_DATA_DIR=/data \
    PHP_CLI_SERVER_WORKERS=4

VOLUME /data
EXPOSE 8080

# Needs SEO_PASSWORD: without it the panel refuses requests that do not come from localhost.
CMD ["sh", "-c", "mkdir -p /data && exec php -S 0.0.0.0:${PORT} -t public"]
