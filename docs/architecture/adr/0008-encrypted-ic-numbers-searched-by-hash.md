# IC numbers are encrypted and searched by hash

IC numbers (and bank account numbers) are stored encrypted with Laravel's `encrypted` cast, so a database leak does not expose them; an HMAC-SHA256 of the 12 digits is stored beside the IC so Staff can still find a user by their full IC number and spot the same IC on two accounts. Encrypted values cannot be searched or partially matched, which is why the hash exists and why search needs the full number. The trade-off is that everything depends on `APP_KEY`: losing or changing it makes every IC and bank number unreadable.
