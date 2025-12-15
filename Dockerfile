FROM php:8.3-cli

WORKDIR /app
COPY script.php /app/script.php

# cron + curl extension is already present in this image, but ensure cron exists
RUN apt-get update && apt-get install -y --no-install-recommends cron \
  && rm -rf /var/lib/apt/lists/*

# Run Thursdays 16:05 (container time). Logs to /var/log/cron.log
RUN echo "5 16 * * 4 php /app/script.php >> /var/log/cron.log 2>&1" > /etc/cron.d/epicfree \
  && chmod 0644 /etc/cron.d/epicfree \
  && crontab /etc/cron.d/epicfree

RUN touch /var/log/cron.log
CMD ["sh", "-c", "cron && tail -f /var/log/cron.log"]
