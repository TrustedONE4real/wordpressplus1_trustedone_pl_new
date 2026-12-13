(function () {
    'use strict';

    // Configuration
    const config = (typeof window !== 'undefined' && window.trendy_config) ? window.trendy_config : {};
    const CACHE_URL = config.cache_url || '/cloud/data/summary-cache.json';
    const API_CHMURA1 = config.api_chmura1 || '/cloud/chmura1/api.php';  // NewsAPI
    const API_CHMURA2 = config.api_chmura2 || '/cloud/chmura2/api.php';  // Google Trends
    const TREND_ITEMS_COUNT = Number(config.items_count || 8);
    const TRENDY_WYSZUKIWAN_URL = config.target_chmura2 || 'https://trustedone.pl/chmura2/';
    const TRENDY_DNIA_URL = config.target_chmura1 || 'https://trustedone.pl/chmura/';

    // DOM Elements (updated to match new HTML structure)
    const dedicatedSearchRoot = document.getElementById('trendy-search-preview'); // Google Trends
    const dedicatedNewsRoot = document.getElementById('trendy-news-preview');     // NewsAPI
    const dedicatedSummaryRoot = document.getElementById('trendy-summary-root');
    const legacyPreviewRoot = document.getElementById('trendy-preview-root');

    let searchPreviewRoot = dedicatedSearchRoot;
    let newsPreviewRoot = dedicatedNewsRoot;
    let summaryRoot = dedicatedSummaryRoot;

    const needsLegacyFallback = (!searchPreviewRoot || !newsPreviewRoot || !summaryRoot) && legacyPreviewRoot;

    if (needsLegacyFallback) {
        const ensureChild = (id, className, ariaLabel) => {
            let el = document.getElementById(id);
            if (el) {
                return el;
            }

            const container = document.createElement('div');
            container.id = id;
            if (className) container.className = className;
            if (ariaLabel) container.setAttribute('aria-label', ariaLabel);
            legacyPreviewRoot.appendChild(container);
            return container;
        };

        if (!searchPreviewRoot) {
            searchPreviewRoot = ensureChild(
                'trendy-search-preview',
                'trendy-preview trendy-preview--legacy',
                'Trendy wyszukiwań'
            );
        }

        if (!newsPreviewRoot) {
            newsPreviewRoot = ensureChild(
                'trendy-news-preview',
                'trendy-preview trendy-preview--legacy',
                'Trendy informacji'
            );
        }

        if (!summaryRoot) {
            summaryRoot = ensureChild(
                'trendy-summary-root',
                'trendy-summary trendy-summary--legacy',
                'Podsumowanie trendów'
            );
        }

        console.info('Trendy preview running in legacy fallback mode – brakujące kontenery dodane do #trendy-preview-root.');
    }

    // Check if elements exist
    if (!searchPreviewRoot || !newsPreviewRoot || !summaryRoot) {
        console.warn('Trendy elements not found', {
            search: !!searchPreviewRoot,
            news: !!newsPreviewRoot,
            summary: !!summaryRoot
        });
        return;
    }

    // Cache for API data
    let cachedData = {
        chmura1: null,
        chmura2: null,
        cache: null
    };

    // Initialize on page load
    init();

    // Main initialization function
    async function init() {
        try {
            // Fetch data from both sources in parallel
            const [cache, chmura1Data, chmura2Data] = await Promise.all([
                fetchCache(),
                fetchChmura1(),
                fetchChmura2()
            ]);

            cachedData = { cache, chmura1: chmura1Data, chmura2: chmura2Data };

            // Display both previews (no toggle, show both simultaneously)
            displaySearchTrends(chmura2Data, TRENDY_WYSZUKIWAN_URL);  // Google Trends in search preview
            displayNewsTrends(chmura1Data, TRENDY_DNIA_URL);          // NewsAPI in news preview

            // Display combined summary
            displayCombinedSummary(cache, chmura1Data, chmura2Data);

        } catch (error) {
            console.error('Trendy error:', error);
            showError('Nie udało się załadować trendów', searchPreviewRoot);
            showError('Nie udało się załadować trendów', newsPreviewRoot);
        }
    }

    // Display Search Trends (Google Trends / Chmura2)
    function displaySearchTrends(chmura2Data, targetUrl) {
        if (!chmura2Data) {
            showError('Brak danych', searchPreviewRoot);
            return;
        }

        const topics = extractTopics(chmura2Data, TREND_ITEMS_COUNT);
        displayTrends(topics, searchPreviewRoot, targetUrl);
    }

    // Display News Trends (NewsAPI / Chmura1)
    function displayNewsTrends(chmura1Data, targetUrl) {
        if (!chmura1Data) {
            showError('Brak danych', newsPreviewRoot);
            return;
        }

        const topics = extractTopics(chmura1Data, TREND_ITEMS_COUNT);
        displayTrends(topics, newsPreviewRoot, targetUrl);
    }

    // Fetch cache JSON file
    async function fetchCache() {
        try {
            const response = await fetch(CACHE_URL);
            if (!response.ok) {
                throw new Error(`Cache HTTP ${response.status}`);
            }
            return await response.json();
        } catch (error) {
            console.warn('Cache fetch failed:', error);
            return null;
        }
    }

    // Fetch Chmura1 (NewsAPI) data
    async function fetchChmura1() {
        try {
            const response = await fetch(API_CHMURA1);
            if (!response.ok) {
                throw new Error(`Chmura1 HTTP ${response.status}`);
            }
            return await response.json();
        } catch (error) {
            console.warn('Chmura1 fetch failed:', error);
            return null;
        }
    }

    // Fetch Chmura2 (Google Trends) data
    async function fetchChmura2() {
        try {
            const response = await fetch(API_CHMURA2);
            if (!response.ok) {
                throw new Error(`Chmura2 HTTP ${response.status}`);
            }
            return await response.json();
        } catch (error) {
            console.warn('Chmura2 fetch failed:', error);
            return null;
        }
    }

    // Extract topics from API data
    function extractTopics(data, limit = TREND_ITEMS_COUNT) {
        const topics = [];

        if (!data || !data.categories) {
            return topics;
        }

        // Iterate through categories and collect topics
        Object.values(data.categories).forEach(category => {
            if (category.topics && Array.isArray(category.topics)) {
                topics.push(...category.topics);
            }
        });

        // Return first N topics
        return topics.slice(0, limit);
    }

    // Display trend cards
    function displayTrends(topics, containerElement, targetUrl = '') {
        if (!topics || topics.length === 0) {
            containerElement.innerHTML = '<p class="trendy-empty">Brak danych</p>';
            return;
        }

        const cards = topics.map(topic => {
            const text = escapeHtml(topic.text || '');
            const status = topic.status || 'stable';
            const statusIcon = getStatusIcon(status);
            const statusClass = `trendy-list__change--${status}`;
            const ariaLabel = targetUrl
                ? (containerElement === searchPreviewRoot
                    ? 'Otwórz pełną chmurę trendów wyszukiwań (nowa karta)'
                    : 'Otwórz pełną chmurę trendów dnia (nowa karta)')
                : '';
            const wrapperStart = targetUrl
                ? `<a class="trendy-list__card" href="${targetUrl}" target="_blank" rel="noopener" aria-label="${ariaLabel}">`
                : '<div class="trendy-list__card">';
            const wrapperEnd = targetUrl ? '</a>' : '</div>';

            return `
                <li class="trendy-list__item">
                    ${wrapperStart}
                        <span class="trendy-list__text">${text}</span>
                        <span class="trendy-list__change ${statusClass}">${statusIcon}</span>
                    ${wrapperEnd}
                </li>
            `;
        }).join('');

        containerElement.innerHTML = `<ul class="trendy-list">${cards}</ul>`;
    }

    // Get status icon based on trend direction
    function getStatusIcon(status) {
        const icons = {
            'new': '↑ nowy',
            'rising': '↗ wzrost',
            'stable': '→ stabilny',
            'falling': '↘ spadek'
        };
        return icons[status] || icons['stable'];
    }

    // Display combined summary from both sources
    function displayCombinedSummary(cache, chmura1Data, chmura2Data) {
        // Use cache descriptions if available
        const chmura1Summary = cache && cache.chmura1 ? cache.chmura1 : null;
        const chmura2Summary = cache && cache.chmura2 ? cache.chmura2 : null;

        // Get timestamps
        const chmura1Time = chmura1Data?.generatedAt || (cache?.timestamp || null);
        const chmura2Time = chmura2Data?.generatedAt || null;

        // Format timestamps
        const time1 = formatTimeAgo(chmura1Time);
        const time2 = formatTimeAgo(chmura2Time);

        // Build summary HTML
        let summaryHTML = '<span class="trendy-summary-top">';

        if (chmura2Time && chmura1Time) {
            summaryHTML += `Wyszukiwania aktualizowane: ${time2} | Informacje: ${time1}`;
        } else if (chmura2Time) {
            summaryHTML += `Wyszukiwania aktualizowane: ${time2}`;
        } else if (chmura1Time) {
            summaryHTML += `Informacje aktualizowane: ${time1}`;
        } else {
            summaryHTML += 'Opisy aktualizowane: przed chwilą';
        }

        summaryHTML += '</span>';

        // Add detailed descriptions
        summaryHTML += '<div class="trendy-summary-details">';

        if (chmura2Summary) {
            summaryHTML += `<p><strong>Wyszukiwania:</strong> ${escapeHtml(chmura2Summary)}</p>`;
        }

        if (chmura1Summary) {
            summaryHTML += `<p><strong>Informacje medialne:</strong> ${escapeHtml(chmura1Summary)}</p>`;
        }

        if (!chmura1Summary && !chmura2Summary) {
            summaryHTML += `<p>Analizujemy dane z Google Trends (wyszukiwania) oraz NewsAPI (informacje medialne) dla Polski. Pokazujemy TOP 8 trendów z każdego źródła.</p>`;
        }

        summaryHTML += '</div>';

        summaryRoot.innerHTML = summaryHTML;
    }

    // Format time difference
    function formatTimeAgo(isoTimestamp) {
        if (!isoTimestamp) {
            return 'przed chwilą';
        }

        try {
            const now = new Date();
            const then = new Date(isoTimestamp);
            const diffMs = now - then;

            const hours = Math.floor(diffMs / (1000 * 60 * 60));
            const minutes = Math.floor((diffMs % (1000 * 60 * 60)) / (1000 * 60));

            if (hours > 0) {
                return `${hours}h temu`;
            } else if (minutes > 0) {
                return `${minutes}m temu`;
            } else {
                return 'przed chwilą';
            }
        } catch (e) {
            return 'przed chwilą';
        }
    }

    // Escape HTML special characters
    function escapeHtml(text) {
        if (typeof text !== 'string') {
            return '';
        }
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    // Show error message
    function showError(message, containerElement) {
        const errorHtml = `<p style="color: #e74c3c; padding: 1rem;">⚠ ${escapeHtml(message)}</p>`;
        if (containerElement) {
            containerElement.innerHTML = errorHtml;
        }
    }
})();
