# Dynamic Scheduling System - User Guide

## Overview

The Dynamic Scheduling System is an enhanced feature for the WhatsApp Marketing Platform that allows senders to create sophisticated, recurring message schedules with dynamic management capabilities.

## Key Features

### 1. Dynamic Scheduling Options
- **One-time messages**: Send at a specific date & time
- **Daily messages**: Send every day at a specified time
- **Weekly messages**: Send on specific days of the week
- **Monthly messages**: Send on specific days of the month
- **Custom intervals**: Send every X days/weeks/months
- **Special dates**: Automated messages for birthdays, anniversaries, festivals

### 2. Message Customization
- Support for text, images, videos, documents
- Personalization with variables ({{name}}, {{phone}}, {{email}})
- Template-based message creation
- Dynamic content based on recipient data

### 3. Dynamic Management
- View upcoming scheduled messages
- Edit, reschedule, or cancel schedules in real-time
- Add/remove recipients from existing schedules
- Update schedule configurations without recreating
- Track delivery and read receipts

## Installation

### Step 1: Database Setup
Run the setup script to install the enhanced scheduling system:

```bash
php setup_dynamic_scheduling.php
```

This will:
- Create new database tables for scheduling
- Add enhanced columns to existing tables
- Set up stored procedures and triggers
- Insert default configuration data

### Step 2: Cron Job Setup
Add this to your crontab for automatic processing:

```bash
*/5 * * * * /usr/bin/php /path/to/your/project/cron/dynamic_scheduler.php >/dev/null 2>&1
```

### Step 3: File Permissions
Ensure the following directories are writable:
- `logs/` - For scheduling logs
- `uploads/` - For media files

## Usage Guide

### Creating Schedule Templates

1. **Access Dynamic Schedule**: Navigate to "Dynamic Schedule" in your sender panel
2. **Create Template**: Click "Create Template" button
3. **Configure Template**:
   - **Template Name**: Give your template a descriptive name
   - **Message Type**: Choose text, image, video, audio, or document
   - **Content**: Enter your message content with variables
   - **Recipients**: Select all contacts, specific class, or individual contacts
   - **Schedule Type**: Choose the recurrence pattern
   - **Schedule Config**: Configure timing based on schedule type

### Schedule Types Configuration

#### One-time Schedule
- Set specific date and time for single execution

#### Daily Schedule
- **Time of Day**: When to send messages each day
- Example: Send daily reminders at 9:00 AM

#### Weekly Schedule
- **Day of Week**: Which day(s) to send (Monday-Sunday)
- **Time of Day**: When to send on those days
- Example: Send weekly reports every Monday at 10:00 AM

#### Monthly Schedule
- **Day of Month**: Which day of the month (1-31)
- **Time of Day**: When to send on that day
- Example: Send monthly newsletter on the 1st at 8:00 AM

#### Custom Interval
- **Interval Value**: Number of units
- **Interval Unit**: Days, weeks, or months
- Example: Send every 45 days

### Creating Active Schedules

1. **Select Template**: Choose from your created templates
2. **Schedule Name**: Give your active schedule a name
3. **Create**: The schedule will start running based on template configuration

### Managing Recipients

#### Adding Recipients
- **All Contacts**: Automatically includes all your contacts
- **Specific Class**: Select one or more contact classes
- **Selected Contacts**: Choose individual contacts

#### Dynamic Recipient Management
- Add new recipients to existing schedules
- Remove recipients from active schedules
- Update recipient lists without recreating schedules

### Special Dates Management

#### Adding Special Dates
1. Navigate to "Special Dates" section
2. Click "Add Special Date"
3. Configure:
   - **Date Type**: Birthday, anniversary, festival, or custom
   - **Event Name**: Name of the special occasion
   - **Contact**: Associate with specific contact (optional)
   - **Event Date**: When the event occurs
   - **Recurring**: Whether it repeats yearly
   - **Custom Message**: Personalized message for the event

#### Special Date Types
- **Birthdays**: Automatic birthday wishes
- **Anniversaries**: Anniversary celebrations
- **Festivals**: Holiday greetings
- **Custom Events**: Any special occasion

## Advanced Features

### Message Personalization

Use these variables in your messages:
- `{{name}}` - Contact's name
- `{{phone}}` - Contact's phone number
- `{{email}}` - Contact's email
- `{{birthday}}` - Contact's birthday
- `{{event_name}}` - Special event name

Example:
```
Hi {{name}}! 

Happy {{event_name}}! 🎉

We hope you have a wonderful day filled with joy and happiness.

Best regards,
Your Team
```

### Schedule Management

#### Viewing Schedules
- **Active Schedules**: Currently running schedules
- **Schedule Details**: View recipients, next run time, statistics
- **Run History**: Track successful and failed executions

#### Modifying Schedules
- **Pause/Resume**: Temporarily stop or restart schedules
- **Update Config**: Change timing without recreating
- **Add Recipients**: Include new contacts
- **Remove Recipients**: Exclude specific contacts

#### Canceling Schedules
- **Cancel**: Permanently stop a schedule
- **Delete**: Remove schedule and all associated data

### API Integration

The system provides REST API endpoints for programmatic access:

#### Get Schedule Templates
```javascript
GET /api/schedule_api.php?action=templates
```

#### Create Active Schedule
```javascript
POST /api/schedule_api.php?action=create_schedule
{
    "template_id": 1,
    "schedule_name": "Weekly Newsletter",
    "schedule_config": {}
}
```

#### Update Schedule
```javascript
PUT /api/schedule_api.php?action=update_schedule
{
    "schedule_id": 1,
    "update_data": {
        "schedule_name": "Updated Name"
    }
}
```

## Troubleshooting

### Common Issues

#### Schedules Not Running
1. Check cron job is set up correctly
2. Verify database tables exist
3. Check logs in `logs/dynamic_scheduler.log`
4. Ensure sender account is active

#### Messages Not Sending
1. Verify WhatsApp API configuration
2. Check message limits and quotas
3. Review recipient phone numbers
4. Check API provider status

#### Template Creation Fails
1. Ensure all required fields are filled
2. Check file upload permissions
3. Verify recipient selection is valid
4. Review database connection

### Log Files

Monitor these log files for debugging:
- `logs/dynamic_scheduler.log` - Scheduler execution logs
- `logs/cron.log` - General cron job logs
- `logs/error.log` - System error logs

### Performance Optimization

#### Database Optimization
- Regular cleanup of old schedule runs
- Index optimization for large datasets
- Archive completed schedules

#### Cron Job Optimization
- Adjust frequency based on needs
- Monitor system resources
- Use database connection pooling

## Best Practices

### Schedule Design
1. **Start Simple**: Begin with basic schedules
2. **Test First**: Use small recipient groups for testing
3. **Monitor Results**: Track delivery success rates
4. **Optimize Timing**: Send when recipients are most active

### Message Content
1. **Personalize**: Use variables for engagement
2. **Keep Relevant**: Ensure content matches audience
3. **Test Variables**: Verify personalization works
4. **Respect Limits**: Follow WhatsApp messaging guidelines

### Recipient Management
1. **Organize Contacts**: Use classes effectively
2. **Regular Updates**: Keep contact lists current
3. **Opt-out Handling**: Respect unsubscribe requests
4. **Data Quality**: Maintain clean contact data

## Support

For technical support or feature requests:
1. Check the troubleshooting section
2. Review log files for errors
3. Contact system administrator
4. Submit feature requests through proper channels

## Version History

### v1.0.0 (Current)
- Initial release of dynamic scheduling system
- Support for all schedule types
- Special dates management
- Dynamic recipient management
- API integration
- Comprehensive logging

---

*This guide covers the complete dynamic scheduling system. For additional help or advanced configuration, please refer to the technical documentation or contact support.*
