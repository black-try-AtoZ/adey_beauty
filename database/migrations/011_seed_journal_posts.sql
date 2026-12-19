-- Seed four introductory Adey Beauty Journal articles.
-- Safe to run more than once: existing article slugs are not duplicated.
-- The first administrator account is used as the article author.

CREATE TABLE IF NOT EXISTS payment_workflow_migrations (
    migration_id VARCHAR(100) NOT NULL PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO blog_posts
    (title, slug, excerpt, content, author_id, status, published_at)
SELECT
    seed.title,
    seed.slug,
    seed.excerpt,
    seed.content,
    author.id,
    'published',
    NOW()
FROM (
    SELECT
        'A Gentle Daily Skincare Routine' AS title,
        'a-gentle-daily-skincare-routine' AS slug,
        'A practical introduction to cleansing, moisturizing and protecting your skin without making your routine complicated.' AS excerpt,
        'A good skincare routine does not need to be complicated. Consistency and choosing products that suit your skin are more useful than collecting many products.\n\nStart with a gentle cleanser. Use it to remove daily dirt, sweat and sunscreen without scrubbing harshly. Choose a formula that leaves your skin feeling comfortable rather than tight or irritated.\n\nNext, apply a moisturizer that suits your skin. Moisturizers help support the skin barrier and reduce dryness. A lighter lotion may feel comfortable on oily skin, while a richer cream may be preferred by dry skin.\n\nIn the morning, finish with a broad-spectrum sunscreen. Follow the product directions and reapply as recommended, especially after sweating, swimming or wiping your face.\n\nAt night, cleanse away the day and moisturize again. You do not need to introduce several active ingredients at once. Begin with a simple routine, observe how your skin responds and make changes gradually.\n\nSkincare is personal. Stop using a product that causes persistent irritation and seek advice from a qualified healthcare professional when needed.' AS content
    UNION ALL
    SELECT
        'Getting to Know Your Skin Type',
        'getting-to-know-your-skin-type',
        'Learn some everyday signs of dry, oily, combination and sensitive skin, and why your routine should respond to how your skin feels.',
        'Understanding your skin can help you choose products more thoughtfully. Skin type is not a permanent label, and it can change with weather, age, hormones and other factors.\n\nDry skin may often feel tight, rough or flaky. A gentle cleanser and a moisturizer with a richer texture may feel more comfortable.\n\nOily skin may look shiny, especially around the forehead, nose and chin. A lightweight, non-comedogenic moisturizer can still be useful. Skipping moisturizer is not automatically the answer to oiliness.\n\nCombination skin may feel oily in some areas and dry in others. You can use a balanced routine and adjust the amount or texture of moisturizer in different areas if needed.\n\nSensitive skin may react easily to fragrance, strong products or frequent changes. A shorter routine with gentle products can make it easier to identify what your skin tolerates.\n\nPay attention to comfort rather than relying only on labels. Introduce products gradually, read directions and stop using anything that causes a reaction. A dermatologist or qualified healthcare professional can help with persistent or severe skin concerns.'
    UNION ALL
    SELECT
        'How to Introduce a New Skincare Product',
        'how-to-introduce-a-new-skincare-product',
        'A careful approach to trying new skincare products can help you notice how your skin responds and avoid changing too many things at once.',
        'Trying a new skincare product can be exciting, but adding several new products at the same time makes it difficult to understand what is working for you.\n\nStart by reading the label and following the product directions. Check the intended use, how often it should be applied and any warnings. More product or more frequent use does not necessarily mean better results.\n\nConsider testing a small amount on a small area of skin first, following the product instructions. Do not apply a product to broken or irritated skin unless a qualified professional has advised you to do so.\n\nIntroduce one new product at a time. Keep the rest of your routine familiar while you observe how your skin responds. This makes it easier to identify which product may be responsible if irritation occurs.\n\nIf you notice burning, swelling, a rash or ongoing irritation, stop using the product. Seek medical advice for a significant or persistent reaction.\n\nBe patient and realistic. Many skincare products are intended for regular use over time. Follow the directions, protect your skin during the day and avoid expecting an overnight transformation.'
    UNION ALL
    SELECT
        'Why Daily Sun Protection Matters',
        'why-daily-sun-protection-matters',
        'Understand the role of sunscreen in an everyday skincare routine and a few simple habits that support sun protection.',
        'Sun protection is an important part of everyday skincare. Sun exposure can affect the skin even when the weather is cloudy, so making protection a regular habit is worthwhile.\n\nChoose a broad-spectrum sunscreen that protects against both UVA and UVB rays. Use the sun protection factor and directions stated on the product label. Apply an adequate amount and cover exposed areas rather than focusing only on the face.\n\nReapply sunscreen as directed on the packaging. Reapplication is particularly important after swimming, sweating or towel drying. Makeup or moisturizer with SPF may not provide the same coverage as a properly applied sunscreen product.\n\nSunscreen works best alongside other protective habits. Seek shade when the sun is strong, wear protective clothing and use a hat and sunglasses when appropriate.\n\nChoose a texture that you are comfortable wearing so that sun protection can become part of your regular routine. If a sunscreen irritates your skin, discontinue it and consider asking a qualified professional about alternatives.\n\nThe most useful routine is one you can follow consistently. Sun protection is not only a seasonal step; it is a practical daily habit.'
) AS seed
CROSS JOIN (
    SELECT id
    FROM users
    WHERE role = 'administrator'
    ORDER BY id ASC
    LIMIT 1
) AS author
;

INSERT IGNORE INTO payment_workflow_migrations (migration_id)
VALUES ('011_seed_journal_posts');
