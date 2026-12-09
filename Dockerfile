FROM python:3.12-slim-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends chromium fonts-liberation fonts-dejavu-core && rm -rf /var/lib/apt/lists/*
RUN pip install --no-cache-dir playwright==1.56.0 flask==3.1.2 gunicorn==23.0.0
WORKDIR /suite
COPY quotation.html project-print.html ./
COPY css css
COPY js js
COPY data data
COPY assets assets
COPY products products
COPY services/pdf /service
RUN useradd --create-home renderer
USER renderer
WORKDIR /service
CMD ["sh", "-c", "exec gunicorn --bind 0.0.0.0:${PORT:-8080} --workers 1 --threads 4 --timeout 180 app:app"]
