# TEC Bot Guard test environment.
# Based on the official WordPress image with WP-CLI added.
FROM wordpress:6.7-php8.2-apache

# Install WP-CLI.
RUN curl -o /usr/local/bin/wp https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar \
    && chmod +x /usr/local/bin/wp

# Ensure the plugins directory exists and is writable.
RUN mkdir -p /var/www/html/wp-content/plugins \
    && chown -R www-data:www-data /var/www/html/wp-content

# Copy the entrypoint that installs plugins and seeds events.
COPY entrypoint.sh /usr/local/bin/tec-entrypoint.sh
COPY seed.sh /usr/local/bin/tec-seed.sh
RUN chmod +x /usr/local/bin/tec-entrypoint.sh /usr/local/bin/tec-seed.sh

# Expose the default Apache port.
EXPOSE 80
