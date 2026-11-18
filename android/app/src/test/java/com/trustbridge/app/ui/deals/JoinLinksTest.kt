package com.trustbridge.app.ui.deals

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

/** Share link / QR text -> deal code. Run: ./gradlew testDebugUnitTest */
class JoinLinksTest {

    @Test fun shareLinkFromServer() = assertEquals("ABC123", joinCodeFrom("https://trustbridge.motoride.site/join/ABC123"))
    @Test fun localServerWithPort() = assertEquals("ABC123", joinCodeFrom("http://10.0.2.2:8000/join/abc123"))
    @Test fun appSchemeLink() = assertEquals("XY7Z9Q", joinCodeFrom("trustbridge://join/xy7z9q"))
    @Test fun plainCodeWithSpaces() = assertEquals("ABC123", joinCodeFrom("  abc123 "))
    @Test fun trailingSlashAndQuery() = assertEquals("ABC123", joinCodeFrom("https://trustbridge.motoride.site/join/ABC123/?utm=wa"))

    @Test fun rejectsOtherThings() {
        assertNull(joinCodeFrom(null))
        assertNull(joinCodeFrom("ABC12"))                                    // too short
        assertNull(joinCodeFrom("ABC1234"))                                  // too long
        assertNull(joinCodeFrom("https://example.com/pay/ABC123"))           // not a join link
        assertNull(joinCodeFrom("https://trustbridge.motoride.site/join/AB-123"))
        assertNull(joinCodeFrom("trustbridge://deals/12"))                   // the payment-return link
    }
}
