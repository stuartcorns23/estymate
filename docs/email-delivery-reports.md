# Email delivery reports (Amazon SES)

Every email Estymate sends to a client (documents, payment reminders, statements) is written to the
email log, shown on the invoice page and on the client's Emails tab. Without any setup, an email
shows as **Sent** once Amazon SES accepts it.

To see **Delivered**, **Bounced** and **Marked as spam** (and optionally when the email was opened),
SES has to report back to the app. This is a one-off setup in the AWS console. Do it in the same
region as your SES sending (`AWS_DEFAULT_REGION`).

1. **SNS topic.** Amazon SNS → Topics → Create topic → Standard, name `estymate-ses-events`.
   Copy its ARN.
2. **Subscribe the app.** In the topic, Create subscription → Protocol `HTTPS` → Endpoint
   `https://estymate.uk/ses/webhook`. Leave "raw message delivery" off. The app confirms the
   subscription itself; refresh the page and it should show **Confirmed**.
3. **Configuration set.** Amazon SES → Configuration sets → Create set, name `estymate`.
   Then Event destinations → Add destination → choose the event types **Deliveries, Hard bounces,
   Complaints, Rejects, Rendering failures, Delivery delays** (and **Opens** if you want "email
   opened" times) → destination type **Amazon SNS** → the topic from step 1.
4. **Tell the app.** In the server's `.env`:

   ```
   SES_CONFIGURATION_SET=estymate
   SES_WEBHOOK_TOPIC_ARN=arn:aws:sns:eu-west-2:123456789012:estymate-ses-events
   ```

   then `php artisan config:cache` (Forge's deploy script does this).
5. **Check.** `php artisan mail:test you@example.com --only=invoice` only tests the design and isn't
   logged, so send a real invoice to yourself instead. Within a minute its email should change to
   Delivered.

If the IAM user that sends email has a policy limited to specific resources, it also needs
`ses:SendRawEmail` on the configuration set (`arn:aws:ses:<region>:<account>:configuration-set/estymate`).

**About "opened".** Email opens use a tracking pixel, which Apple Mail and some others load
automatically, so treat them as a hint. The more reliable signal is **Viewed by client**, recorded
when the client opens the online invoice page (from the button in the email) or downloads its PDF
there. Views by people in your own business, and by link-checking bots, are not counted.
