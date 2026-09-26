=== BE Media from Production ===
Tags: image, images, media, staging, local, development
Requires at least: 6.2
Tested up to: 6.8
Stable tag: 1.12.1

For developers - Uses local media when available, and uses the production server for the rest.

== Description ==

When redesigning a website with a large uploads directory, you might not need all those uploads in your development
or staging environment, but you also don't want to see broken images throughout the site.

This plugin lets you use the production server for missing media. Define the production URL using a constant `BE_MEDIA_FROM_PRODUCTION_URL` or filter `be_media_from_production_url`.

In all cases, if a local file exists, it will be used in preference to the remote file.

== Installation ==

Once the plugin is installed, add the following constant to wp-config.php with your production URL.

```
define( 'BE_MEDIA_FROM_PRODUCTION_URL', 'https://production.example.com' );
```

Alternatively, you can use the filter in your theme's functions.php file, a core functionality plugin, or a mu-plugin:

```
add_filter( 'be_media_from_production_url', function() {
	return 'https://production.example.com';
});
```

In case you are running Bedrock, wp-starter or similar, you can use the following filter to modify the base url of your local website to make sure the image replacement works.

```
add_filter( 'be_media_from_production_local_site_url', function() {
	return home_url();
});
```

**Using with WP Migrate**

[WP Migrate](https://deliciousbrains.com/wp-migrate-db-pro/) can push and pull databases between environments and transfer media files along with the database.

When redesigning a website, I keep all the media on my development server and push up new media uploads along with the database.

Set up a "push" profile to push your local database to the development server. Make sure "Media Files" is checked and select "Compare, then upload".

Set up a "pull" profile to pull the development database locally. Do not include media in your pull. Any missing media will be handled by BE Media from Production.
