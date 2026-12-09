FROM node:24-slim

# FFmpeg imajın içinde gelir; sunucuya ayrıca kurmak gerekmez.
# Debian'ın FFmpeg paketi NVENC desteğiyle derlenmiştir (ekran kartı için bkz. docker-compose.yml).
RUN apt-get update \
    && apt-get install -y --no-install-recommends ffmpeg \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --omit=dev

COPY src ./src

# WORK_DIR: S3 kipinde kaynağın indirildiği ve çıktının hazırlandığı geçici klasör.
# INPUT_ROOT / OUTPUT_ROOT: yalnızca STORAGE_DRIVER=fs (paylaşılan klasör) kipinde kullanılır.
ENV NODE_ENV=production \
    PORT=4000 \
    WORK_DIR=/tmp/transcoder \
    INPUT_ROOT=/data/input \
    OUTPUT_ROOT=/data/output

RUN mkdir -p /data/input /data/output /tmp/transcoder && chown -R node:node /data /tmp/transcoder
USER node

EXPOSE 4000

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s \
    CMD node -e "fetch('http://127.0.0.1:' + process.env.PORT + '/health').then(r => process.exit(r.ok ? 0 : 1)).catch(() => process.exit(1))"

CMD ["node", "src/server.js"]
