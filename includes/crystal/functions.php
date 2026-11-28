<?php

function currentUrl()
{

    $protocol = strpos(strtolower($_SERVER['SERVER_PROTOCOL']), 'https') === FALSE ? 'http' : 'https';
    $host = $_SERVER['HTTP_HOST'];
    $script = $_SERVER['SCRIPT_NAME'];
    $params = $_SERVER['QUERY_STRING'];

    $param = substr($params, stripos($params, "lang="), 7);

    $query = str_replace($param, "", $params);

    $clean = str_replace("&&", "&", $query);

    return $protocol . '://' . $host . $script . '?' . trim($clean, "&");
}

function redirectToCurrentPage()
{
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? "https://" : "http://";
    $currentURL = $protocol . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];

    header("Location: $currentURL");
    exit;
}

// Should be in security class, but for now, this is a quick fix to check if the user has access to the page
function hasAccessWith(array $userRoles, array $accessArgs): bool
{
    // 1. Get the keys of the user roles that have a value of 1
    $strictKeys = array_keys($userRoles, 1, true);
    
    // 2. Safely get session roles (ensuring it's an array, not a string)
    $sessionRoles = (array)($_SESSION['roles'] ?? []);

    // 3. MERGE them into a flat array instead of nesting them
    $usersAccess = array_merge($sessionRoles, $strictKeys);

    // 4. Compare the flat array against your required access arguments
    return !empty(array_intersect($usersAccess, $accessArgs));
}


function lang()
{
    $l = filter_input(INPUT_GET, 'lang');
    return empty($l) ? 'en' : $l;
}

function page()
{
    $p = filter_input(INPUT_GET, 'page');
    return (!isset($p)) ? 1 : $p;
}

function limit()
{
    $l = filter_input(INPUT_GET, 'limit');
    return (!isset($l)) ? 10 : $l;
}

function search()
{
    $s = filter_input(INPUT_GET, 'search');
    return (!isset($s)) ? '' : $s;
}

function filter()
{
    $f = filter_input(INPUT_GET, 'filter');
    return (!isset($f)) ? '' : $f;
}

// expected format column_(desc | asc)
function order()
{
    $o = filter_input(INPUT_GET, 'order');
    return (!isset($o)) ? '' : $o;
}

function getPagin($pageNo)
{
    return "page=$pageNo&lang=" . lang() . "&limit=" . limit();
}

function action()
{
    $a = filter_input(INPUT_GET, 'action');
    return (!isset($a)) ? '' : $a;
}

function timeformat($t)
{
    date_default_timezone_set('America/Phoenix');
    $newTime = strtotime($t);
    $myFormatForView = date("m/d/y g:i A", $newTime);
    return $myFormatForView;
}

function sanitize($data)
{
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

// values match with db look up from table publication_status_lookup
function strToCss($value = 'not-started')
{
    switch (strtolower($value)) {
        case 'finished':
            return 'finished';
        case 'in progress':
        case 'inprogress':
            return 'inprogress';
        case 'review needed':
            return 'needs-review';
        case 'review in progress':
            return 'being-reviewed';
        case 'finished no ref found':
            return 'no-ref-found';
        default:
            return 'not-started';
    }
}

function returnStrToCss(){

    return "function strToCss(value)
        {
            value = value.toLowerCase();
            switch (value) {
                case 'finished':
                    return 'finished';
                case 'in progress':
                case 'inprogress':
                    return 'inprogress';
                case 'review needed':
                    return 'needs-review';
                case 'review in progress':
                    return 'being-reviewed';
                case 'finished no ref found':
                    return 'no-ref-found';
                default:
                    return 'not-started';
            }
        }";

}



/**
 * Sorts a given comma-separated string of tracks and removes repeated values.
 * 
 * @param string $trackStr The input string containing comma-separated track identifiers.
 * @return string A string with unique track identifiers sorted naturally and separated by commas.
 */
function fnSortUniqueTracks($trackStr = ""): string
{

    // Split the string into an array
    $tracks = explode(',', $trackStr ?? '');

    // Remove any empty array values
    $tracks = array_filter($tracks);

    // Remove duplicates
    $tracks = array_values(array_unique($tracks));

    // Sort the array naturally
    natsort($tracks);

    // If you need to convert it back to a string
    $sortedUniqueString = implode(',', $tracks);

    // Output for demonstration
    return $sortedUniqueString;
}

/** 
 * Builds the HTML for a list of indices.
 * 
 * @param string $id The ID for the container div.
 * @param string $class The CSS class for the container div.
 * @param array $listOfIndicies The list of indices to include.
 * @return string The HTML for the indices list.
 */
function buildBuildIndcies( $id, $listOfIndicies, $class): string
{

    $html = '<div id="' . htmlspecialchars((string)$id, ENT_QUOTES, 'UTF-8') . '" class="' . htmlspecialchars((string)$class, ENT_QUOTES, 'UTF-8') . '" style="max-height: 300px; overflow-y: auto;">';
    foreach ($listOfIndicies as $value) {
        $html .= '<li><a class="dropdown-item" data-value="' . htmlspecialchars((string)$value['indices_id'], ENT_QUOTES, 'UTF-8') . '" '
            . 'href="?publication_id=' . rawurlencode((string)($publication_id ?? ''))
            . '&index_id=' . rawurlencode((string)$value['indices_id'])
            . '&pub_type=' . rawurlencode((string)($pub_type ?? '')) . '">'
            . htmlspecialchars((string)$value['name'], ENT_QUOTES, 'UTF-8')
            . '</a></li>';
    }
    $html .= '</div>';


    return $html;
}