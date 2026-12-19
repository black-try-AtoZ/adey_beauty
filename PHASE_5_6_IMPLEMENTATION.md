# Adey Beauty — Phase 5 & 6

## Included

### Phase 5
- Public `contact.php` with server-side validation and CSRF protection.
- `contact_messages` storage and administrator inbox at `admin/contact-messages.php`.
- Footer and primary navigation links for Contact and Journal.
- Optional HTTPS-only social profile links configured through `SOCIAL_INSTAGRAM_URL`, `SOCIAL_FACEBOOK_URL`, `SOCIAL_TIKTOK_URL`, and `SOCIAL_YOUTUBE_URL`.

### Phase 6
- Public `blog.php` and `blog-post.php` pages.
- Administrator article management at `admin/blog.php`, with draft/published states.
- Safe plain-text article rendering (HTML is escaped, not executed).
- Database-driven dashboard sales/order charts, payment method breakdown, best sellers, low-stock list and quick links.
- Responsive editorial styling, hover effects, scroll reveal and reduced-motion support.

## Database deployment

Back up the production database. Apply migrations 001 through 007 in order. Migration 007 creates `contact_messages` and `blog_posts`. Do not run the migration against production without a backup.

## Social links

Set only the official HTTPS profile URLs in the Render environment. Leave unset to hide the social section. No profile URLs are fabricated or hardcoded.

## Blog operation

Sign in as administrator, open Admin → Blog, create an article, save as Draft to keep it private or select Published to publish it. Cover images accept HTTPS URLs. Article body is plain text with paragraph breaks and is HTML-escaped when rendered.

## Contact workflow

Customer submissions are stored in TiDB. Administrator can review messages and update status to New, Read, Replied or Archived. This implementation does not send email notifications; configure SMTP separately if notifications are required.

## Verification limitations

PHP syntax and JavaScript syntax can be checked locally. A live database migration, production dashboard query execution and contact/blog browser workflows must still be tested against a staging TiDB database. Social links require the store's real account URLs.
