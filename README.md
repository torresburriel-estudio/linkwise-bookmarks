# Linkwise Bookmarks for WordPress

Show your public [Linkwise](https://linkwise.torresburriel.com/) bookmarks on your WordPress site: a full list grouped by month and a widget with the latest ones.

Linkwise is a place to save the links you find interesting. This plugin takes your **public** bookmarks (never the private ones) and keeps a copy on your site, so your page loads fast and never goes empty if Linkwise cannot be reached.

[**Download the latest version**](https://github.com/torresburriel-estudio/linkwise-bookmarks/releases/latest) · [See it working](https://dani.torresburriel.com/enlaces/) · [En español](#en-español)

## What you get

- **A full list** with the `[linkwise]` shortcode, grouped by month, with title, domain, date, description and tags. It stays manageable as it grows: 30 bookmarks per page, a month archive and tags that filter the list.
- **A widget**, «Linkwise: latest bookmarks», for any sidebar.
- **Two ways to receive your bookmarks:** Linkwise sends them when they change, or your site reads your Linkwise RSS feed every hour.
- **English and Spanish** included.
- **No tracking.** The plugin sends nothing about your site or your visitors.

## Installation

1. Download `linkwise-blog.zip` from the [latest release](https://github.com/torresburriel-estudio/linkwise-bookmarks/releases/latest).
2. In WordPress, go to **Plugins › Add New › Upload Plugin**, choose the zip and activate it.
3. Go to **Settings › Linkwise** and write your Linkwise username.
4. Add `[linkwise]` to a page, or the «Linkwise: latest bookmarks» widget to a sidebar.

> Use the release zip, not GitHub's green «Code › Download ZIP» button. The release zip has the right folder name, so future updates replace the plugin instead of installing a second copy.

## How bookmarks reach your site

### Option 1. Linkwise sends them (recommended)

Every time you save, edit or delete a public bookmark, Linkwise sends the full list to your site. It is instant and it also works when your hosting cannot reach Linkwise.

1. In WordPress, open **Settings › Linkwise** and copy **your site address** and the **key for Linkwise**.
2. In Linkwise, open **Settings › Connect with WordPress**, paste both and press **Test connection**.

### Option 2. Your site reads your RSS feed

Choose «Read my RSS feed every hour» in **Settings › Linkwise**. Nothing to set up in Linkwise: your feed lives at `https://linkwise.torresburriel.com/u/<username>/rss`.

This option depends on your server being able to connect to Linkwise. If it cannot, use option 1 (see [Troubleshooting](#troubleshooting)).

## Showing your bookmarks

| Shortcode | Shows |
| --- | --- |
| `[linkwise]` | All your public bookmarks, grouped by month |
| `[linkwise limit="20"]` | The latest 20 |
| `[linkwise tag="ai"]` | Only bookmarks tagged `ai` |
| `[linkwise per_page="50"]` | 50 bookmarks per page (30 by default) |
| `[linkwise archive="0"]` | Without the month archive |

On the full list, visitors can jump to any month in the archive, page through older bookmarks and click a tag to see only the bookmarks that have it. The list updates in place, without reloading the page: the browser's back button works, results are announced to screen readers and, without JavaScript, the same links work as normal links. Those filtered and paged views are marked `noindex`, so search engines only index the main list.

The widget lets you choose the title, the number of bookmarks and an optional link to the page with the full list.

## For theme developers

```php
// Bookmarks stored on the site, newest first. No call to Linkwise.
$bookmarks = linkwise_get_bookmarks( 5 );        // latest 5
$ai        = linkwise_get_bookmarks( 0, 'ai' );  // all tagged "ai"

foreach ( $bookmarks as $b ) {
	// $b['url'], $b['titulo'], $b['descripcion'], $b['fecha'] (timestamp), $b['etiquetas'] (array)
}

// Your theme styles the output: the plugin's minimal CSS is not loaded.
add_theme_support( 'linkwise' );

// Purge page caches when the list changes.
add_action( 'linkwise_bookmarks_changed', 'my_purge_cache' );
```

When a visitor filters or pages the list, the plugin fires a `linkwise:updated` event on `document`, with the new page in `event.detail.doc`. Use it to refresh parts of your theme that depend on the list, such as a table of contents:

```js
document.addEventListener('linkwise:updated', function (e) {
	var fresh = e.detail.doc.querySelector('.my-toc');
	if (fresh) { document.querySelector('.my-toc').innerHTML = fresh.innerHTML; }
});
```

CSS classes: `.linkwise`, `.linkwise-archivo`, `.linkwise-filtro`, `.linkwise-paginas`, `.linkwise__mes`, `.linkwise__lista`, `.linkwise__enlace`, `.linkwise__titulo`, `.linkwise__meta`, `.linkwise__descripcion`, `.linkwise__etiquetas` and `.linkwise-widget`.

## Receiving endpoint

For anyone building a service that pushes bookmarks to this plugin. Every request needs the site's key in `Authorization: Bearer <key>` (or `X-Linkwise-Key: <key>`). A wrong or missing key gets `401`.

**Send the full list** (it replaces the previous one):

```http
POST /wp-json/linkwise/v1/bookmarks
Authorization: Bearer <key>
Content-Type: application/json

{"bookmarks":[{"url":"https://example.com/","title":"Example","description":"…","created_at":"2026-12-04T18:31:29Z","tags":["web","tool"]}]}
```

Answer: `200 {"ok":true,"bookmarks":40}`

**Test the connection** (stores nothing):

```http
POST /wp-json/linkwise/v1/bookmarks
Authorization: Bearer <key>
Content-Type: application/json

{"test":true}
```

Answer: `200 {"ok":true,"site":"Site name","plugin":"2.0.2","stored":40}`

`GET /wp-json/linkwise/v1/ping` gives the same answer, but some hosting firewalls block that path, so prefer the `{"test":true}` request.

## Troubleshooting

**The RSS feed cannot be read from my server («Connection timed out»).** Some hosting companies block outgoing connections to certain cloud providers. In Spain, internet providers also block shared cloud IP addresses during football matches, by court order requested by LaLiga. In both cases, switch to option 1: Linkwise connects to your site, and that direction is not blocked.

**Test connection says «403 Forbidden» with an HTML page.** That page comes from your hosting firewall, not from WordPress (WordPress answers `401` to a wrong key). Make sure Linkwise tests with `POST …/bookmarks` and `{"test":true}`, which uses the same address as the deliveries.

**Test connection says «404».** The plugin is not active, or your site has «Plain» permalinks. Go to **Settings › Permalinks** and choose any other option.

**The list on my page is not updated.** If your site uses a page cache, it may show the old list for a while. Hook `linkwise_bookmarks_changed` to purge it, or purge it by hand.

## Privacy

The plugin connects to Linkwise only to read the public RSS feed of the username you set (option 1 sends nothing at all from your site). It does not set cookies, it does not load anything from Linkwise in your visitors' browsers and it sends no data about your visitors. Linkwise [privacy policy](https://linkwise.torresburriel.com/privacy) and [terms](https://linkwise.torresburriel.com/terms).

## Releasing a new version

1. Change the version in `linkwise-blog.php` (header and `LINKWISE_VERSION`) and in `readme.txt` (`Stable tag` and changelog).
2. Commit and push to `main`.
3. The [Release workflow](.github/workflows/release.yml) sees the new version, builds `linkwise-blog.zip` and publishes the release `vX.Y.Z`. If that version is already released, it does nothing.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

Made by [Torresburriel Estudio](https://www.torresburriel.com/).

---

## En español

Muestra en tu web WordPress los enlaces públicos que guardas en [Linkwise](https://linkwise.torresburriel.com/): la lista completa agrupada por meses con el código corto `[linkwise]` y un widget con los últimos. Nunca muestra los enlaces privados.

1. Descarga `linkwise-blog.zip` de la [última versión](https://github.com/torresburriel-estudio/linkwise-bookmarks/releases/latest) y súbelo en **Plugins › Añadir nuevo › Subir plugin**.
2. En **Ajustes › Linkwise**, escribe tu usuario de Linkwise.
3. Recomendado: en Linkwise, abre **Settings › Connect with WordPress**, pega la dirección de tu web y la clave que aparece en Ajustes › Linkwise y pulsa **Test connection**. Así Linkwise envía los enlaces en cuanto cambian, aunque tu hosting no pueda conectar con Linkwise.
4. Pon `[linkwise]` en una página o el widget «Linkwise: últimos enlaces» en una barra lateral.

El plugin está en inglés y en español. Si tu hosting está en España y no consigue leer el RSS, usa el envío desde Linkwise: durante los partidos de fútbol, las operadoras bloquean direcciones de proveedores en la nube por orden judicial a petición de LaLiga, y el envío desde Linkwise no se ve afectado.
