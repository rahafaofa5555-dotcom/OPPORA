# Long text and character limits

Users type names, titles and descriptions that can be long, contain no spaces (for example a URL or a repeated brand name), or be written in Arabic. This note records how the interface keeps that text readable and why each field has the limit it has.

## Layout rules

- **Wrapping.** The page body uses `overflow-wrap: anywhere`, so an unbroken string wraps inside its box instead of pushing the page sideways. Table headers and buttons opt out (`overflow-wrap: normal`), so labels such as "Under Review" never split mid-word. These base rules sit in Tailwind's `@layer base`, so utilities can still override them.
- **Direction.** User text carries the `user-text` utility (`unicode-bidi: plaintext; text-align: start`). Each paragraph takes its direction from its first strong character, so an Arabic title is right-aligned and reads right to left, while the English text around it is unchanged.
- **Flex and grid children** that hold user text get `min-w-0`, so they can shrink below the width of their longest word.
- **Lists and cards clamp, details show everything.** Dashboard tables and search cards show up to three lines of a title (`line-clamp-3`) and keep the full text in a tooltip (`title`). The opportunity details page, applicant details and every form show the whole text. Nothing is cut off where it is the only place to read it.
- **Tables.** The company dashboard table is shown from 1024 px; below that the same rows are cards. The table sits in a horizontal scroll container, so a long word can never push columns outside the card.
- **Fixed-size controls.** Buttons and status badges do not shrink or wrap (`shrink-0 whitespace-nowrap`); the user's name in the navigation bar is truncated with the full name in a tooltip.

Checked on 28 December 2026 against a local copy filled with long, unbroken and Arabic text, at 375, 768, 1024 and 1440 px wide, for every student and company page. A script measured every element in the page and found none extending past the viewport (except inside a scroll container), and screenshots were reviewed by eye.

## Character limits

Every limit is defined once for the server in `app/Support/TextLimits.php` and once for the browser in `resources/js/limits.js`. `tests/Feature/TextLimitsTest.php` fails if the two lists differ. Forms stop typing at the limit (`maxLength`), and long fields show a "used / limit" counter. The server checks again, so the limit holds for requests sent outside the forms.

Limits count characters, not bytes, so 100 Arabic letters fit a 100-character limit even though they take 200 bytes.

| Field | Limit | Why |
| --- | --- | --- |
| Full name | 100 | Long enough for a full Arabic or Western name with several family names; longer is almost always pasted text. |
| Email | 254 | The longest address SMTP can deliver (RFC 5321). |
| Company name | 120 | Fits long official names, for example a 93-character name like "… International Creative Technology and Design Solutions Company for Digital Innovation", with room to spare. |
| Industry | 100 | Chosen from a list; the limit only bounds older free-text values. |
| Location | 150 | Room for a city, district and street address. |
| Website | 255 | Common URL length limit; longer addresses are rare and hard to read. |
| Company description | 2000 | About a page; enough to describe a company without becoming a document. |
| University | 150 | Fits full faculty names such as "University of Tripoli, Faculty of Information Technology". |
| Major | 100 | Programme names are short; 100 leaves room for a specialisation. |
| Skill or interest | 50 each, 30 of each | A tag is a short label; 50 fits "Interaction Design and User Research". |
| Opportunity title | 150 | Titles are scanned in lists; 150 fits a detailed title in three lines. |
| Opportunity field | 100 | Chosen from a list. |
| Opportunity description | 5000 | A full role description. |
| Requirements, responsibilities | 3000 each | A full bulleted list, one item per line. |
| Search text | 100 | A search is a few words; longer input only slows the query. |

### Records saved before these limits

Before this change most text fields allowed 255 characters, so real records (for example the Artizen company profile and its opportunities) may already be longer than the new limits. They are not shortened or changed. When the owner edits such a record, the limit for that field is the larger of the field's limit and the length already stored, on the server and in the form. The owner can save other changes without first shortening old text, and the old text can be shortened but not lengthened. Only the owner's own record counts: another company's text never widens a limit. Existing long skills stay on a student's profile; new ones must fit 50 characters.

The browser counts some symbols outside the basic character set (most emoji) as two characters, while the server counts them as one. The browser is then slightly stricter than the server, never more lenient.
