#!/bin/bash
##############################################
# Kanuhub Fahrtenbuch - Verification & Cache Clear
# Führen Sie dieses Script auf Ihrem Server aus
##############################################

echo "======================================"
echo "Kanuhub FAHRTENBUCH - VERIFICATION"
echo "======================================"
echo ""

# 1. Git Pull
echo "1. Pulling latest changes..."
git pull origin claude/add-trailer-route-input-01XkU5cyFDsqtwBGzRVSfdx2
echo ""

# 2. Verify Time Inputs
echo "2. Verifying TIME INPUTS (should show NO step attribute):"
echo "-----------------------------------------------------------"
grep 'id="trip_start_time"' includes/modals/new-trip-modal.php
grep 'id="trip_end_time"' includes/modals/new-trip-modal.php
grep 'id="end_trip_end_time"' includes/modals/end-trip-modal.php
echo ""

# 3. Check for old step attributes
echo "3. Checking for OLD step=900 attributes (should be empty):"
echo "-----------------------------------------------------------"
grep -r 'step="900"' includes/modals/*.php && echo "❌ FOUND OLD ATTRIBUTES!" || echo "✓ No step=900 found - CORRECT!"
echo ""

# 4. Verify APIs exist
echo "4. Verifying RESERVATION APIs:"
echo "-----------------------------------------------------------"
ls -lh api/reservations/
echo ""

# 5. Clear PHP OPcache
echo "5. Clearing PHP OPcache..."
echo "-----------------------------------------------------------"
if command -v php &> /dev/null; then
    php -r "if(function_exists('opcache_reset')){opcache_reset();echo 'OPcache cleared\n';}else{echo 'OPcache not enabled\n';}"
fi
echo ""

# 6. Clear Apache/Nginx Cache
echo "6. Restarting Web Server..."
echo "-----------------------------------------------------------"
if command -v systemctl &> /dev/null; then
    if systemctl is-active --quiet apache2; then
        echo "Restarting Apache..."
        sudo systemctl restart apache2 && echo "✓ Apache restarted"
    elif systemctl is-active --quiet nginx; then
        echo "Restarting Nginx..."
        sudo systemctl restart nginx && echo "✓ Nginx restarted"
        if systemctl is-active --quiet php*-fpm; then
            echo "Restarting PHP-FPM..."
            sudo systemctl restart php*-fpm && echo "✓ PHP-FPM restarted"
        fi
    fi
else
    echo "ℹ Manual restart required: sudo systemctl restart apache2"
fi
echo ""

# 7. Set correct permissions
echo "7. Setting correct file permissions..."
echo "-----------------------------------------------------------"
chmod -R 755 includes/modals/
chmod -R 755 api/
echo "✓ Permissions set"
echo ""

# 8. Final verification
echo "======================================"
echo "VERIFICATION COMPLETE!"
echo "======================================"
echo ""
echo "Next steps:"
echo "1. Open browser in INCOGNITO mode"
echo "2. Navigate to your site"
echo "3. Open DevTools (F12) → Network Tab"
echo "4. Enable 'Disable Cache'"
echo "5. Reload page (Ctrl+F5)"
echo ""
echo "If still seeing old version:"
echo "- Clear browser cache completely"
echo "- Try different browser"
echo "- Check server logs for errors"
echo ""
