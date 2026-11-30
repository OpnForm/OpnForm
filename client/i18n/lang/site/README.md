# Languages on the public site

Add a locale to [the public locale registry](../../../data/public-site/locales.json) and give it a dictionary here. Its code must match a locale in the [Nuxt configuration](../../../nuxt.config.ts). The public site's default language stays on URLs without a prefix. A locale's formatting tag controls numbers and currency, and its language tag is used for HTML, search annotations and public account requests.

- `core` publishes the home page, pricing and account entry routes. `full` also includes the rest of the showcase. [The routing helper](../../../lib/public-site-routes.js) controls which URLs each language advertises, including individual translated guides.
- A non-English locale can provide `suggestion.continue` and `suggestion.stay` labels in the registry for the browser-language prompt on the English homepage.
- Use the source keys in `en.json` and keep interpolation variables, brand names and plan names intact. Full dictionaries share the same set of keys. Review the translated demos, image copy and account errors alongside the page copy.
- For full coverage, add the integration guides under `client/content/integrations/<locale>/` and the abuse report labels in [the abuse report dictionary](../../../data/public-site/abuse-report-labels.json). Only list a guide in [the translated routes file](../../../data/public-site/translated-route-slugs.json) once its translation exists in every full locale. The terms and privacy policy use the English source.
- For account messages, make sure Laravel [accepts the locale](../../../../api/config/app.php) and has `auth.php`, `passwords.php` and `validation.php` in its language resources. Regional tags may share a frontend locale code, as `/pt` does with `pt-BR`.
- Keep guides out of a new locale’s coverage until their content is ready. Verify the footer switch, canonical, alternate links, mobile layout and signup flow before publishing.
- The catalogue of templates, customer forms and private product routes have independent language rules.
