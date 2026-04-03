# Admin Profile Picture Feature

## Overview
The admin management system now supports profile picture uploads for administrator accounts.

## Features

### Upload Profile Pictures
- **Supported Formats**: JPG, JPEG, PNG, GIF
- **Maximum File Size**: 5MB
- **Storage Location**: `uploads/profile_images/`

### Display Profile Pictures
- Profile pictures displayed in administrator list
- Fallback to initials if no picture uploaded
- Circular avatar design with hover effects

### Update Profile Pictures
- Replace existing pictures when editing
- Old pictures automatically deleted
- Preview new pictures before saving

## Usage

### Adding Admin with Profile Picture
1. Click **Add New Admin**
2. Fill required fields
3. Click **Choose File** under **Profile Picture**
4. Select image (JPG, PNG, or GIF)
5. Preview appears automatically
6. Click **Add Admin**

### Updating Profile Picture
1. Click on admin row to edit
2. Scroll to **Administrator Information**
3. Click **Choose File** under **Profile Picture**
4. Select new image
5. Preview appears
6. Click **Update Account**

## Technical Details

### Database Column
```sql
ALTER TABLE admins 
ADD COLUMN profile_picture VARCHAR(255) NULL AFTER full_name;
```

### File Naming
```
admin_{unique_id}_{timestamp}.{extension}
```

### Security
- File type validation
- File size validation (5MB max)
- Unique file naming
- .htaccess protection in uploads directory
- PHP execution disabled in uploads

## Installation Complete

Migration has been run successfully:
- ✓ profile_picture column added to admins table
- ✓ uploads/profile_images/ directory created
- ✓ .htaccess security file created

## Troubleshooting

**Upload fails**: Check directory permissions (755)
**Images not displaying**: Verify file path and permissions
**Invalid file type**: Use only JPG, PNG, or GIF
**File too large**: Reduce image size (max 5MB)
