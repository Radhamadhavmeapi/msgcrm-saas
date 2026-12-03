---
title: Turn on two-factor login (2FA)
summary: Protect your account with a 6-digit code from an app on your phone, on top of your password.
section: account
order: 12
minutes: 6
level: beginner
app: /settings/security
next: [team-roles, notification-settings, switch-panels]
keywords: 2fa, two factor, two-step, otp, authenticator, google authenticator, microsoft authenticator, security, recovery codes, password, login code, change password
---

## What this does

**Two-factor login (2FA)** asks for a second thing when you log in: a 6-digit code from an app on your phone.
Even if someone steals your password, they cannot log in without your phone.

Example: The owner of Patel Sweets turns on 2FA because her login can see all customer chats and pay bills.

## Before you start

- A phone with an **authenticator app** (an app that shows a new 6-digit code every 30 seconds). Free options: Google Authenticator, Microsoft Authenticator.
- Your :app password.
- A safe place for your **recovery codes** (a notebook in a locked drawer, or a password manager).

## Steps

### Turn on 2FA

1. In the left menu, click **Settings**.
2. Under **Account**, click **Security**.
3. You may see a **Confirm password** page first. This is a safety check. Type your password and click **Confirm password**. It is not asked again for a few hours.

   ![The Confirm password page that may appear before Security settings](/docs/img/account/confirm-password.webp)

4. Scroll down to **Two-factor authentication**.

   ![The Two-factor authentication section with the Enable 2FA button highlighted](/docs/img/account/security-2fa.webp)

5. Click **Enable 2FA**.
6. A window shows a QR code. Open your authenticator app on your phone.
7. In the app, tap **+** (add account), then **Scan a QR code**.
8. Scan the QR on your screen. Can't scan? Copy the code under **or, enter the code manually** and type it in the app.
9. The app now shows :app with a 6-digit code. Click **Continue** on your computer.
10. Type the 6-digit code from the app.
11. Click **Confirm**.

### Save your recovery codes

12. Back on the Security page, click **View recovery codes**.
13. Write the codes down or save them in a password manager. Each code works **once**.
14. Keep them away from your phone. If you lose the phone, these codes are your way back in.

### Log in with 2FA

1. Type your email and password as usual.
2. On the **Authentication code** page, open your authenticator app.
3. Type the current 6-digit code for :app and click **Continue**.
4. No phone? Click **login using a recovery code** and type one of your recovery codes.

## Check it worked

- The Security page now shows a **Disable 2FA** button and the recovery codes section.
- Next time you log in, you are asked for a 6-digit code.

## Tips & common mistakes

- **Code not accepted?** Codes change every 30 seconds. Type the newest one. Make sure your phone's time is set to automatic.
- **Changed your phone?** Before you reset the old phone, log in, click **Disable 2FA**, and turn it on again with the new phone.
- **Used up your recovery codes?** Click **Regenerate codes** to get a fresh set. The old ones stop working.
- Lost both phone and codes? Contact your platform's support. They must check who you are first, so it takes time.
- You can also change your password on the same page, under **Update password**.

> [!TIP]
> Ask every team member who can see customer data to turn on 2FA too.

## Next

- [Add your team and choose roles](/docs/team-roles)
- [Choose your notifications](/docs/notification-settings)
- [Switch between panels](/docs/switch-panels)
