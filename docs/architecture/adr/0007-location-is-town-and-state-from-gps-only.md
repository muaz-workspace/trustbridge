# Location is town and state from GPS, never coordinates

A User's Area (e.g. "Kajang, Selangor") must be detected from the phone's GPS, may not be typed, and is required (detected in the last 120 minutes) to create or join a Deal. The phone sends the coordinates once; the server turns them into a town and state from an offline data file and stores only that text, never the coordinates. This gives the other Party a real sense of where someone trades from without TrustBridge ever holding a user's exact position, and without depending on an online geocoding service.

## Consequences

- Fake-GPS (mock) positions are refused on the phone, and positions outside Malaysia are refused by the server.
- The emulator must be fed a Malaysian GPS fix during testing.
