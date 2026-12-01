/**
 * Fahrtenbuch – Custom Autocomplete (ersetzt <datalist> für Chromium Kiosk)
 * Multi-Wort-Suche, scrollbar, Touch-freundlich
 */

function _khAcFindExact(source, text) {
    if (!text || !window.khAcData || !window.khAcData[source]) return null;
    return window.khAcData[source].find(function(item) {
        return item.text === text;
    }) || null;
}

function _khAcInit(input) {
    if (input._khAcReady) return;
    input._khAcReady = true;

    var $input = $(input);
    var source = $input.attr('data-ac-source');
    if (!source) return;

    var $wrapper = $('<div class="kh-autocomplete"></div>');
    $input.before($wrapper);
    $wrapper.append($input);

    var $dropdown = $('<div class="kh-autocomplete-dropdown"></div>');
    $wrapper.append($dropdown);

    var activeIndex = -1;

    function showResults(query) {
        var data = (window.khAcData && window.khAcData[source]) || [];
        var q = (query || '').toLowerCase().trim();

        var filtered;
        if (q.length === 0) {
            filtered = data;
        } else {
            var words = q.split(/\s+/).filter(function(w) { return w.length > 0; });
            filtered = data.filter(function(item) {
                return words.every(function(word) {
                    return item.search.indexOf(word) !== -1;
                });
            });
        }

        if (filtered.length === 0) {
            $dropdown.removeClass('show').empty();
            return;
        }

        var html = '';
        filtered.forEach(function(item, idx) {
            html += '<div class="kh-autocomplete-item" data-index="' + idx + '">' +
                    _khAcHighlight(item.text, q) + '</div>';
        });
        $dropdown.html(html).addClass('show');
        activeIndex = -1;

        $dropdown.find('.kh-autocomplete-item').on('click touchend', function(e) {
            e.preventDefault();
            e.stopPropagation();
            var idx = parseInt($(this).attr('data-index'));
            var selected = filtered[idx];
            if (selected) {
                $input.val(selected.text);
                $dropdown.removeClass('show').empty();
                $input.trigger('kh:select', [selected]);
                $input.trigger('input');
            }
        });
    }

    function _khAcHighlight(text, query) {
        if (!query) return text;
        var words = query.split(/\s+/).filter(function(w) { return w.length > 0; });
        var result = text;
        words.forEach(function(word) {
            var regex = new RegExp('(' + word.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'gi');
            result = result.replace(regex, '<strong>$1</strong>');
        });
        return result;
    }

    $input.on('focus', function() { showResults($input.val()); });
    $input.on('input', function() { showResults($input.val()); });

    $input.on('keydown', function(e) {
        var items = $dropdown.find('.kh-autocomplete-item');
        if (!items.length || !$dropdown.hasClass('show')) return;
        if (e.keyCode === 40) {
            e.preventDefault();
            activeIndex = Math.min(activeIndex + 1, items.length - 1);
            items.removeClass('active');
            $(items[activeIndex]).addClass('active');
            items[activeIndex].scrollIntoView({ block: 'nearest' });
        } else if (e.keyCode === 38) {
            e.preventDefault();
            activeIndex = Math.max(activeIndex - 1, 0);
            items.removeClass('active');
            $(items[activeIndex]).addClass('active');
            items[activeIndex].scrollIntoView({ block: 'nearest' });
        } else if (e.keyCode === 13) {
            if (activeIndex >= 0 && activeIndex < items.length) {
                e.preventDefault();
                $(items[activeIndex]).trigger('click');
            }
        } else if (e.keyCode === 27) {
            $dropdown.removeClass('show').empty();
        }
    });

    $(document).on('mousedown touchstart', function(e) {
        if (!$(e.target).closest($wrapper).length) {
            $dropdown.removeClass('show').empty();
        }
    });
}

// Autocomplete für vorhandene und dynamisch erstellte Felder
$(document).ready(function() {
    $('.kh-ac-input').each(function() { _khAcInit(this); });

    var observer = new MutationObserver(function(mutations) {
        mutations.forEach(function(mutation) {
            mutation.addedNodes.forEach(function(node) {
                if (node.nodeType === 1) {
                    if ($(node).hasClass('kh-ac-input')) _khAcInit(node);
                    $(node).find('.kh-ac-input').each(function() { _khAcInit(this); });
                }
            });
        });
    });
    observer.observe(document.body, { childList: true, subtree: true });
});
