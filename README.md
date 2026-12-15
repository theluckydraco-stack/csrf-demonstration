# Cross-Site Request Forgery (CSRF) Demonstration

I developed a PHP and SQLite web application to demonstrate how cross-site request forgery can exploit an authenticated browser session to perform unintended account changes.

The application includes vulnerable and protected modes, demonstrating the attack and its prevention through server-side CSRF token validation. Both modes can be tested locally using the accompanying web application and cross-platform launchers in the portable package.

## Application Design

The demonstration consists of two locally hosted websites running on separate ports.

| Component | Implementation |
|---|---|
| Website A | PHP application for authentication and notification email management |
| Website B | HTML page used to simulate a forged account update |
| Database | SQLite for persistent account storage |
| Session management | PHP server-side sessions |
| Launcher | PHP with Windows, macOS and Linux startup scripts in the portable package |

### Website A — Account Management

I implemented an account settings application that allows authenticated users to update their notification email.

![Account management application](screenshots/01-vulnerable-initial-account.png)

*Figure 1: Authenticated account settings.*

The application uses password hashing, parameterised SQL queries, session-based authentication and server-side email validation.

| Mode | Email update requirements |
|---|---|
| Vulnerable | Authenticated session |
| Protected | Authenticated session and valid CSRF token |

### Website B — Attack Simulation

Website B presents a course resources page containing a revision notes download button. The page remains unchanged across both security modes, allowing the effectiveness of the CSRF countermeasure to be evaluated against the same request.

![Attack simulation page](screenshots/03-site-b-download-lure.png)

*Figure 2: Website B's simulated download page.*

### Browser Security Context

Both websites use `127.0.0.1` but run on different ports, making them cross-origin but same-site. The browser's same-site cookie policy permits the session cookie on the submitted request. The same-origin policy restricts reading responses across origins but permits ordinary HTML form submissions. No browser security controls need to be disabled.

## Vulnerability Demonstration

The vulnerable implementation verifies whether the user is authenticated but does not validate whether the email change was initiated through the application's own form.

I signed in as Alice and updated the notification email to `legitimate@example.test` to establish the initial account state.

![Legitimate email update](screenshots/02-vulnerable-legitimate-update.png)

*Figure 3: Notification email before the forged request.*

Interacting with Website B's download button submitted an unintended email-change request to Website A through the authenticated browser session.

![Forged request accepted](screenshots/04-vulnerable-forged-update.png)

*Figure 4: Notification email changed to `redirected@example.test`.*

### HTTP Request Analysis

Using the browser's developer tools, I examined the request and response associated with the unintended account change.

![Request and response headers](screenshots/network/01-vulnerable-post-303.png)

*Figure 5: POST request returning HTTP 303 See Other.*

![Forged request payload](screenshots/network/02-forged-form-data.png)

*Figure 6: Submitted form data without a CSRF token.*

The application accepted the request because it contained a valid authenticated session. Authentication established the user's identity but did not establish their intention to change the email address.

Repeating the same interaction after signing out returned HTTP 401 Unauthorized.

![Unauthenticated request rejected](screenshots/network/04-logged-out-401-page-and-network.png)

*Figure 7: Request rejected without an authenticated session.*

## Security Implementation

I implemented the synchronizer token pattern to prevent forged requests from modifying account settings.

The application generates a cryptographically secure 32-byte token using PHP's `random_bytes()` function, stores it in the server-side session and includes its hexadecimal representation in the legitimate form.

The `requireToken()` function uses `hash_equals()` to compare the submitted token against the session token before executing the database update.

### Countermeasure Validation

With protected mode enabled, I successfully updated the notification email through Website A's legitimate form.

![Legitimate protected update](screenshots/06-protected-legitimate-update.png)

*Figure 8: Successful account update in protected mode.*

Repeating the interaction with Website B returned HTTP 403 Forbidden because the request did not contain a valid CSRF token.

![Forged request rejected](screenshots/network/05-protected-403-page-and-network.png)

*Figure 9: Server-side rejection of the forged request.*

A subsequent protected-mode test confirmed that the stored notification email remained unchanged.

![Protected account state](screenshots/10-protected-email-unchanged-after-rejection.png)

*Figure 10: Notification email preserved following request rejection (separate protected-mode run).*

### Session Security

The implementation also regenerates the session ID and CSRF token upon successful authentication, destroys the session on logout and requires token validation for login and logout operations in both modes.

## Security Testing

| Test | HTTP response | Account state |
|---|---|---|
| Legitimate update — vulnerable mode | 303 See Other | Updated |
| Forged request — authenticated, vulnerable mode | 303 See Other | Unintentionally updated |
| Forged request — signed out | 401 Unauthorized | Update rejected |
| Legitimate update — protected mode | 303 See Other | Updated |
| Forged request — authenticated, protected mode | 403 Forbidden | Update rejected |

The results demonstrate that server-side CSRF token validation prevents the unintended account modification while preserving legitimate application functionality.

Testing was conducted on macOS using PHP 8.5.12 and browser developer tools. Windows and Linux runtimes are provided in the portable package but have not been tested by the original author.

## Getting Started

The portable package includes PHP and SQLite. Extract the entire package into a writable directory.

| Operating system | Launcher |
|---|---|
| Windows 10/11 (x64) | `Start Windows.cmd` |
| macOS 12+ (Intel or Apple Silicon) | `Start macOS.command` |
| Linux (x64 or ARM64) | `sh "Start Linux.sh"` |

To run directly from the source repository, install PHP 8.1 or later with PDO SQLite enabled and run `php launch.php` from the project directory. The platform launchers require the bundled runtime in the portable package.

1. Select **Vulnerable** or **Protected** mode.
2. Select **Both websites**.
3. Sign in to Website A using the demonstration account.

| | |
|---|---|
| Username | `alice` |
| Password | `LabOnly-47!` |

| Website | Local address |
|---|---|
| Account Management | http://127.0.0.1:8000/account/ |
| Attack Simulation | http://127.0.0.1:8001/ |

Use both websites within the same browser profile. Press Enter in the launcher to stop the application.

### Project Structure

| File or directory | Purpose |
|---|---|
| `site-a/account/index.php` | Authentication, account management and CSRF protection |
| `site-b/index.html` | Forged request simulation |
| `init.php` | Database initialisation |
| `launch.php` | Application startup and shutdown |
| `screenshots/` | Security testing evidence |
| `data/` | Generated database, sessions and logs (excluded from Git) |

The application is intended for local security testing and demonstration.

## References

- [OWASP — Cross-Site Request Forgery Prevention](https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html)
- [OWASP — Testing for CSRF](https://owasp.org/www-project-web-security-testing-guide/latest/4-Web_Application_Security_Testing/06-Session_Management_Testing/05-Testing_for_Cross_Site_Request_Forgery)
- [MDN — Same-Origin Policy](https://developer.mozilla.org/en-US/docs/Web/Security/Same-origin_policy)
- [MDN — Set-Cookie](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Set-Cookie)
