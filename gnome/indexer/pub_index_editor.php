<?php

$SECURITY->isLoggedIn();

if (empty($_SESSION['indexer_csrf_token'])) {
    $_SESSION['indexer_csrf_token'] =
        bin2hex(random_bytes(32));
}

use gnome\classes\model\PublicationIndex as PublicationIndex;
use gnome\classes\model\Publication as Publication;
use gnome\classes\model\Indices as Indices;
use gnome\classes\service\IndicesKeywordService;


// require_once(__DIR__ . '/../includes/crystal/functions.php');


$lang = lang();

$PublicationIndex = new PublicationIndex();
$Publication = new Publication();
$Indices = new Indices();
$IndicesKeywordService = new IndicesKeywordService();


$publication_id =
    $german =
    $english =
    $english_name =
    $german_name =
    $author =
    $date =
    $raw_html =
    $publication_type_id =
    $is_ready =
    $title =
    $publication_index_id =
    $notes =
    $publicationType =
    $publicationName =
    $publicationAbbr = '';


$indices_id = filter_input(INPUT_GET, 'index_id') ? filter_input(INPUT_GET, 'index_id') : "";
$publication_id = filter_input(INPUT_GET, 'publication_id') ? filter_input(INPUT_GET, 'publication_id') : "";
$pub_type = filter_input(INPUT_GET, 'pub_type') ? filter_input(INPUT_GET, 'pub_type') : null;

// var_dump($_SESSION);
// var_dump($Indices->canUserAccess($indices_id, $_SESSION['username']));


if ($indices_id === "" || $publication_id === "") {
    $_SESSION['actionResponse'] = "Either Publication or Index was not selected, Try again";
    header("Location: indices.php");
    exit();
}

$name = '';
$description_html = '';
$highlight_color = '';
$text_color = '';


$indexHtmlRs =  $Indices->getIndex($indices_id);
extract($indexHtmlRs);

// Select Statements:
$publication = $Publication->getPublication($publication_id);
$optionalFieldsAns = $Indices->getOptionalFieldsWithAnswer($indices_id, $publication_id);


// need to add master keyword list to keyword list
$publicationIndex = (object) $PublicationIndex->getIndexPublication($indices_id, $publication_id);


$keywordsMeta = $PublicationIndex->getIndexKeywordMeta($indices_id);
$listOfIndicies = $Indices->fetchIndices();
$indexWriteRoles = ['can_write', 'can_admin', 'is_owner', 'admin', 'super_admin'];
$canEditPublicationIndex = hasAccessWith(
    $Indices->canUserAccess($indices_id, $_SESSION['username']),
    $indexWriteRoles
);
$listOfpublications = [];

extract($publication);

$statusLookup = $PublicationIndex->getPublicationStatusLookup();

if (!is_null($pub_type)) {
    $publicationType = $Publication->getPublicationType($pub_type);
    $publicationName = $publicationType['name'];
    $publicationAbbr = $publicationType['abbreviation'];
    $listOfpublications = $Publication->getPublicationIds($pub_type);
}

?>
<!DOCTYPE html>
<html>


<head>
    <meta charset="utf-8">
    <?php include __DIR__ . '../../includes/head.inc.php'; ?>

    <link rel="stylesheet" href="/css/dragger.css" />
    <!-- web components -->
    <script src="../assets/js/indexer.js"></script>
    <script src="../assets/js/spinner.js"></script>
    <script src="/js/lib/jquery/jquery.min.js"></script>
    <script src="/js/lib/jquery/jquery-ui.min.js"></script>
    <script src="/js/lib/popper/popper.min.js"></script>
    <script src="/js/lib/bootstrap/bootstrap.min.js"></script>

    <style id="eNum">
        /** test enumeration change */
        .eNum.on::before {
            content: attr(id);
            color: var(--rgba-primary-0);
            font-weight: bold;
        }

        .eNum::before {
            content: '';
        }

        .highlighter {
            color: <?= $text_color ?>;
            background-color: <?= $highlight_color ?>;
        }
    </style>
    <style title="metaCss">
        [class*=sub-meta-] {
            display: 'none'
        }

        .chip:not(:has(li)) {
            display: inline-block;
        }
    </style>
    <style>
        /* Used for the shift select tracks */
        .text-select-active * {
            user-select: none;
            cursor: pointer;
        }

        /* Used for the shift select tracks */
        .keyword-select-active * {
            /* user-select: none; */
            cursor: crosshair;
        }
    </style>

    <!-- keyword class -->
    <script type="module" src="../assets/js/component-web/keyword.js"></script>
</head>

<body class="">
    <?php include __DIR__ . '../../includes/topnav.inc.php'; ?>
    <?php include '../includes/sidebar.inc.php'; ?>
    <main id="main" class="main">
        <div class="pagetitle">
            <h1>Publication : <strong><?= $publication_id ?></strong></h1>
            <nav>
                <ol class="breadcrumb">
                    <li class="breadcrumb-item">
                        <a href="/gnome/index.php">Home</a>
                    </li>
                    <li class="breadcrumb-item">
                        <a href="/gnome/indexer/indices.php">Indices</a>
                        <span tabindex="0"
                            title="Index Summary"
                            class="index-summary"
                            data-bs-toggle="popover"
                            data-bs-trigger="focus"
                            data-bs-html="true"
                            data-bs-custom-class="wide-popover"
                            data-bs-content="<?= htmlspecialchars($description_html); ?> <br> <div class='text-end'><a href='/gnome/indexer/index_detail.php?index_id=<?= $indices_id ?>&action=edit&lang=en' target='_blank'>Edit index Summary</a></div>">
                            (<?= htmlspecialchars($name) ?>)
                        </span>

                        <div class="btn-group">
                            <button id="btnChangIndexer"
                                class="btn btn-light btn-sm dropdown-toggle btn-change-indexer"
                                type="button"
                                data-bs-toggle="dropdown"
                                data-bs-popper-config='{"strategy":"fixed"}'
                                aria-expanded="false">
                            </button>

                            <ul class="dropdown-menu p-2" aria-labelledby="btnChangIndexer" style="z-index: 1060;">
                                <input type="input" class="form-control mb-2" id="indexIds" placeholder="Filter indices...">

                                <div id="indexIdsDropdown" style="max-height: 300px; overflow-y: auto;">
                                    <?php foreach ($listOfIndicies as $key => $value) : ?>
                                        <li>
                                            <a class="dropdown-item" data-value="<?= $value['indices_id'] ?>" href="?publication_id=<?= $publication_id ?>&index_id=<?= $value['indices_id'] ?>&pub_type=<?= $pub_type ?>">
                                                <?= $value['name'] ?>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </div>
                            </ul>
                        </div>

                    </li>
                    <li class="breadcrumb-item">
                        <a href="/gnome/indexer/indexlinks.php?index_id=<?= $indices_id; ?>&lang=<?= lang(); ?>&pub_type=<?= $pub_type; ?>"><?= $publicationName; ?> (<?= $publicationAbbr; ?>)</a>
                    </li>
                    <li class="breadcrumb-item active">

                        Editing (<?= $publication_id; ?>)

                        <div class="btn-group">
                            <button id="btnChangPub"
                                class="btn btn-light btn-sm dropdown-toggle btn-change-indexer"
                                type="button"
                                data-bs-toggle="dropdown"
                                data-bs-popper-config='{"strategy":"fixed"}'
                                aria-expanded="false">
                            </button>

                            <ul class="dropdown-menu p-2" aria-labelledby="btnChangPub" style="z-index: 1060;">
                                <input type="input" class="form-control mb-2" id="publicationIds" placeholder="Filter publications...">

                                <div id="publicationIdsDropdown" style="max-height: 300px; overflow-y: auto;">
                                    <?php foreach ($listOfpublications as $key => $value) : ?>
                                        <?php if ($value['publication_id'] === $publication_id) continue; // Skip the current publication 
                                        ?>

                                        <li>
                                            <a class="dropdown-item" data-value="<?= $value['publication_id'] ?>"
                                                href="/gnome/indexer/pub_index_editor.php?publication_id=<?= $value['publication_id'] ?>&index_id=<?= $indices_id; ?>&pub_type=<?= $pub_type ?>">
                                                <?= $value['publication_id'] ?>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </div>
                            </ul>
                        </div>

                    </li>
                </ol>
            </nav>
        </div><!-- End Page Title -->

        <section class="section">


            <?php if ($canEditPublicationIndex && !(array)$publicationIndex) : ?>
                <div class="initializer">
                    <div class="alert" style="background-color: #000; border-color: #dee2e6; color: #fff;" role="alert">
                        No publication index data found for this publication, to activate the editor please click the button below.
                    </div>
                    <button type="button" class="btn btn-primary save-btn" id="initIndexer">Initialize Editor</button>
                </div>
            <?php endif; ?>

            <div id="publicationCloneBanner" class="alert alert-info d-none" role="alert"></div>

            <?php if ($canEditPublicationIndex) : ?>
                <div class="card sticky-sub" id="stickySub" style="z-index: 1020;">
                    <div class="nat card-header pb-0">
                        <!-- Fixed tabs: Changed 'data-toggle' to 'data-bs-toggle' -->
                        <ul class="nav nav-tabs custom_tab_on_editor border-bottom-0" id="myTab" role="tablist">
                            <li class="nav-item" role="presentation">
                                <a class="nav-link active" id="main-tab" data-toggle="tab" href="#row_seetings_main_tab" role="tab" aria-controls="main" aria-selected="true">Main</a>
                            </li>
                            <li class="nav-item" role="presentation">
                                <a class="nav-link" id="keywords-tab" data-toggle="tab" href="#keywords_tab" role="tab" aria-controls="keywords" aria-selected="false">Keywords</a>
                            </li>
                            <li class="nav-item" role="presentation">
                                <a class="nav-link" id="questions-tab" data-toggle="tab" href="#questions_tab" role="tab" aria-controls="questions" aria-selected="false">Yes or No</a>
                            </li>
                            <li class="nav-item" role="presentation">
                                <a class="nav-link" id="notes-tab" data-toggle="tab" href="#notes_tab" role="tab" aria-controls="notes" aria-selected="false">Notes</a>
                            </li>
                            <li class="nav-item ms-auto" role="presentation">
                                <a class="nav-link" id="clone-tab" href="#clone_tab" aria-controls="clone" aria-selected="false"
                                    data-bs-toggle="modal" data-bs-target="#modalCloner">Clone</a>
                            </li>
                            <!-- <li class="nav-item ms-auto" role="presentation"> -->
                            <!-- detach button -->
                            <!-- <button class="btn btn-primary detach-btn" id="edit_row_btn" data-bs-toggle="tooltip" title="Detach Control Panel">
                                        <i class="ri-arrow-right-up-fill"></i>
                                    </button> -->
                            <!-- </li> -->
                        </ul>

                    </div>


                    <div class="card-body --tab">
                        <div class="tab-content" id="myTabContent">

                            <!-- TRACKS PANNEL -->
                            <div class="tab-pane fade show active" id="row_seetings_main_tab" role="tabpanel" aria-labelledby="main-tab">
                                <div class="row mb-1">
                                    <div class="col-7">
                                        <div class="mb-2">
                                            <label for="edit_project_name" class="form-label">
                                                <i class="bi bi-info-circle-fill" data-bs-toggle="tooltip" title="Summary is a reference to the index and the publication and not to the publication ONLY"></i>
                                                Summary</label>
                                            <textarea name="" id="summary" class="form-control"><?= htmlspecialchars(trim($publicationIndex->summary ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                                        </div>
                                        <div class="mb-2">

                                            <label for="edit_project_name" class="form-label">
                                                <i class="bi bi-info-circle-fill" data-bs-toggle="tooltip" title="AKA Tracks"></i>
                                                Sentences
                                            </label>
                                            <textarea name="" id="track" class="form-control" disabled="disabled"><?= htmlspecialchars(trim($publicationIndex->tracks ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                                        </div>
                                    </div>
                                    <div class="col-5">
                                        <div class="alert alert-primary" role="alert">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="toggle-visability">
                                                <label class="form-check-label" for="toggle-visability">Show tracks<span id="toggle-visability-tag"> - off</span></label>
                                            </div>
                                        </div>
                                        <div class="alert alert-primary" role="alert">
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="checkbox" id="tracks-show" value="showSelectedTracks" onchange="tracksHighlighter(this.checked)" checked="checked">
                                                <label class="form-check-label" for="tracks-show">Show Selected Tracks</label>
                                            </div>
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="checkbox" id="keywords-show" value="showSelectedKeywords" onchange="Highlighter.toggleVisibility(this.checked)" checked="checked">
                                                <label class="form-check-label" for="keywords-show">Show Selected Keywords</label>
                                            </div>
                                        </div>
                                        <div class="alert alert-primary" role="alert">
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="radio" id="select-keywords-radio" name="activeState" value="selectOff" checked="checked">
                                                <label class="form-check-label" for="select-keywords-radio">Select Off</label>
                                            </div>
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="radio" id="select-tracks-radio" name="activeState" value="selectTracks">
                                                <label class="form-check-label" for="select-tracks-radio">Select Track</label>
                                            </div>
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="radio" id="select-keywords-radio-2" name="activeState" value="selectKeywords">
                                                <label class="form-check-label" for="select-keywords-radio-2">Select keywords</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>


                            <!-- KEYWORDS PANNEL -->
                            <div class="tab-pane fade keywords-tab" id="keywords_tab" role="tabpanel" aria-labelledby="keywords-tab">
                                <div class="row mb-1 sticky-sub-nav"><!-- sticky sub nab stays on screen for RS items -->
                                    <div class="col-md-6 gap-2">
                                        <div class="input-group">
                                            <span class="input-group-text" id="add-keyword-tooltip"><i class="bi bi-info-circle-fill" data-bs-toggle="tooltip" title="Add a single word or multiple words separated by a ( , )"></i></span>
                                            <input type="text" class="form-control" id="addkeywords" name="addkeywords" placeholder="Keywords" data-publication-index-id="<?= (int) ($publicationIndex->publication_index_id ?? 0) ?>" aria-describedby="add-keyword-tooltip">
                                            <button class="btn btn-primary" onclick="Highlighter.runAddKeyword()" data-bs-toggle="tooltip" title="Add keywords">
                                                + <i class='bx bxs-save'></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="col-md-5 gap-2">
                                        <div class="input-group">
                                            <span class="input-group-text" id="filter-tooltip"><i class="bi bi-info-circle-fill" data-bs-toggle="tooltip" title="To filters keywords just start typing"></i></span>
                                            <input type="text" class="form-control" onkeyup="filterKeywordsHandler(this);" value="" placeholder="Filter" aria-label="Filter Keywords" aria-describedby="filter-tooltip">
                                        </div>
                                    </div>
                                    <div class="col-md-1 text-end">
                                        <span data-bs-toggle="dropdown">
                                            <button class="btn btn-success" aria-expanded="false" data-bs-toggle="tooltip" title="keyword Options">
                                                <i class='bi bi-gear'></i>
                                            </button>
                                        </span>
                                        <ul class="dropdown-menu">
                                            <li class="form-check">
                                                <input type="checkbox" class="form-check-input" id="showMeta" onchange='showMetaHandler(this);'>
                                                <label class="form-check-label" for="showMeta">
                                                    Show Meta
                                                </label>
                                            </li>
                                            <li class="form-check">
                                                <input type="checkbox" class="form-check-input" id="filterMetaOnly" checked onchange='filterMetaOnlyHandler(this);'>
                                                <label class="form-check-label" for="filterMetaOnly">
                                                    Filter Meta Only
                                                </label>
                                            </li>
                                            <li class="form-check">
                                                <input type="checkbox" class="form-check-input" id="referenceKeywordOnly" checked onchange='filterReferenceKeywordHandler(this);'>
                                                <label class="form-check-label" for="referenceKeywordOnly">
                                                    Show Ref Keywords Only
                                                </label>
                                            </li>
                                        </ul>
                                    </div>
                                </div>


                                <div class="accordion mb-3" id="accordionExample">
                                    <div class="accordion-item">
                                        <h2 class="accordion-header" id="headingOne">
                                            <button class="accordion-button gap-2" type="button" data-bs-toggle="collapse" data-bs-target="#collapseOne" aria-expanded="true" aria-controls="collapseOne">
                                                <i class="bi bi-info-circle-fill" data-bs-toggle="tooltip" title="Master Keyword list can only be modified in the Indices Keyword Management section"></i> Master Keyword list
                                            </button>
                                        </h2>
                                        <div id="collapseOne" class="accordion-collapse collapse" aria-labelledby="headingOne" data-bs-parent="#accordionExample">
                                            <div class="accordion-body">
                                                <div id="masterKeywordsContainer">
                                                    <div id="masterKeywordList">
                                                        <?php
                                                        $mKeyWords = $IndicesKeywordService->getIndicesMasterKeywords($indices_id);
                                                        $mKeyWords = is_null($mKeyWords) ? [] : $mKeyWords;

                                                        $keywordsArray = [];
                                                        foreach ($mKeyWords as $word) {
                                                            $keywordsArray[] = $word['value'];
                                                        }
                                                        sort($keywordsArray);
                                                        echo htmlspecialchars(implode(', ', $keywordsArray), ENT_QUOTES, 'UTF-8');
                                                        ?>
                                                    </div>
                                                </div>

                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <fieldset class="publication-keyword-container">

                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <legend>Keywords for <strong><?= $publication_id ?></strong> and <strong><?= $name ?></strong></legend>
                                        <button class="btn btn-warning btn-sm"
                                            data-bs-toggle="tooltip"
                                            title="Show the json representation of the keywords for debugging"
                                            onclick="$('#keywordBlock').toggle()">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                    <div id="keywordsContainer">
                                        <div id="keywordChips">
                                            <!----    keywords as chips    --->
                                            <?php

                                            $keyWords = $publicationIndex->keywords ?? [];

                                            foreach ($keyWords as $word) :
                                                $dataSelected = [];
                                                $metahtml = '';
                                                foreach ($word->metas as $meta) {

                                                    $dataSelected[] = $meta->id;
                                                    $metaValue = htmlspecialchars($meta->value, ENT_QUOTES, 'UTF-8');
                                                    $metahtml .= "<li class='sub-meta-$meta->id'>
                                                                            <strong>$metaValue</strong>
                                                                        </li>";
                                                }

                                            ?>

                                                <div class="chip --nf" id="chip-keyword-<?= $word->id ?>" data-chip-val="<?= htmlspecialchars($word->value, ENT_QUOTES, 'UTF-8') ?>">
                                                    <i class="bi bi-menu-button-wide-fill meta-control" data-keyword-id="<?= $word->id ?>" data-selected-meta="<?= implode(',', $dataSelected) ?>"></i>
                                                    <span class="word-jump"><?= htmlspecialchars($word->value, ENT_QUOTES, 'UTF-8') ?></span>
                                                    <?php if (!$word->locked) : ?>
                                                        <span class="closebtn" onclick="Highlighter.runRemoveKeyword(<?= (int) ($publicationIndex->publication_index_id ?? 0) ?>, <?= $word->id ?>)">&times;</span>
                                                    <?php else : ?>
                                                        <span class="lock-btn" data-bs-toggle="tooltip" title="Cant be deleted here. Part of master keyword list."><i class="ri-lock-2-fill"></i></span>
                                                    <?php endif; ?>
                                                    <?= $metahtml ?>
                                                </div>
                                            <?php endforeach; ?>
                                            <!----    keywords as chips    --->
                                        </div>

                                        <!-- init hides create a dropdown -->
                                        <div id="meta-checkboxes" class="hide-disp" data-publication-index-id="<?= (int) ($publicationIndex->publication_index_id ?? 0) ?>" data-keyword-id="">
                                            <?php foreach ($keywordsMeta as $meta) : ?>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" id="meta_<?= $meta['indices_keyword_meta_id'] ?>" data-indices-keyword-meta-id="<?= $meta['indices_keyword_meta_id'] ?>" data-indices_id="<?= $indices_id ?>" onchange="metaStage(event)">
                                                    <label class="form-check-label" for="meta_<?= $meta['indices_keyword_meta_id'] ?>">
                                                        <?= htmlspecialchars($meta['meta'], ENT_QUOTES, 'UTF-8') ?>
                                                    </label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>


                                        <!-- textarea for keywords json for debugging -->
                                        <div id="keywordTextarea">
                                            <textarea name="" id="keywordBlock" class="form-control collapse"><?= htmlspecialchars(json_encode($publicationIndex->keywords ?? [], JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8') ?></textarea>
                                        </div>


                                    </div>
                                </fieldset>
                            </div>
                            <!-- QUESTIONS PANNEL -->
                            <div class="tab-pane fade" id="questions_tab" role="tabpanel" aria-labelledby="questions-tab">
                                <div class="row">
                                    <div class="col-6">Question?</div>
                                    <div class="col-3">YES</div>
                                    <div class="col-3">NO</div>
                                </div>
                                <?php foreach ($optionalFieldsAns as $row) : ?>
                                    <?php if (!empty($row['is_deleted'])) continue; ?>

                                    <div class="row">
                                        <div class="col-6" style="margin: auto;"><?= htmlspecialchars($row["optional_field"], ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="col-3">
                                            <input type="radio" value='1' id="rad-yes-<?= $row["indices_optional_field_id"] ?>" name="yesNo-<?= $row["indices_optional_field_id"] ?>" <?= $row["optional_field_value"] == 1 ? 'checked' : '' ?>>
                                            <label for="rad-yes-<?= $row["indices_optional_field_id"] ?>">Yes</label>
                                        </div>
                                        <div class="col-3">
                                            <input type="radio" value='0' id="rad-no-<?= $row["indices_optional_field_id"] ?>" name="yesNo-<?= $row["indices_optional_field_id"] ?>" <?= $row["optional_field_value"] == 0 ? 'checked' : '' ?>>
                                            <label for="rad-no-<?= $row["indices_optional_field_id"] ?>">No</label>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <!-- NOTES PANNEL -->
                            <div class="tab-pane fade" id="notes_tab" role="tabpanel" aria-labelledby="notes-tab">
                                <div class="form-group">
                                    <label for="edit_project_name">Notes to others</label>
                                    <!-- <input type="text" id="row_id"> -->
                                    <textarea name="notes" id="notes" class="form-control"><?= htmlspecialchars(trim($publicationIndex->notes ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- card footer -->
                        <div class="card-footer --bg text-muted">
                            <div class="input-group mb-0">
                                <label class="input-group-text" for="publication_status">Select</label>
                                <select class="form-select"
                                    aria-label="Index Status"
                                    name="publication_status"
                                    id="publication_status"
                                    onchange="updateDropdownColor()">
                                    <?php
                                    if (empty($publicationIndex->publication_index_status)) {
                                        $selectStatus = 'Not started';
                                    } else {
                                        $selectStatus = $publicationIndex->publication_index_status;
                                    }
                                    ?>

                                    <?php foreach ($statusLookup as $row) : ?>
                                        <option
                                            class="<?= strToCss($row["publication_status_lookup"]) ?>"
                                            value="<?= $row["publication_status_lookup"] ?>"
                                            <?= $row["publication_status_lookup"] == $selectStatus ? 'selected' : '' ?>>
                                            <?= $row["publication_status_lookup"] ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" class="btn btn-primary save-btn" id="saveIndex">Save changes</button>
                            </div>

                        </div>
                    </div>
                </div>
            <?php else : ?>
                <!-- User does not have permission to edit the publication -->
                <div class="alert alert-danger" role="alert">
                    You do not have permission to edit this publication. Please contact the administrator for access.
                </div>
            <?php endif; ?>


            <!-- missing image box -->
            <div class="row d-none mb-3" id="missing-images-alert-container">
                <div class="col-lg-3 indexer">

                    <aside>
                        The following images are missing:
                        and need to be added manually to the <code>media/images/publication</code> folder for the publication to display correctly.
                    </aside>


                </div>
                <div class="col-lg-9" id="missing-images-alert">
                </div>
            </div>
            <!-- missing image box end -->

            <div class="row">
                <div class="col-lg-12">
                    <div class="card">
                        <div class="card-body" style="padding-top:20px;">
                            <div id="publication_container" class="">
                                <?= $raw_html ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

    </main>


    <!-- modal for cloner -->
    <div class="modal fade"
        id="modalCloner"
        tabindex="-1"
        data-bs-backdrop="static"
        data-bs-keyboard="false"
        aria-labelledby="modalClonerLabel"
        aria-hidden="true">

        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title" id="modalClonerLabel">
                        Clone Publication Mappings
                    </h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="cloneConatiner">
                    <div class="alert alert-info" role="alert">

                        Clone the selected tracks and publication keywords from

                        <strong>
                            <?= htmlspecialchars(
                                $publication_id,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </strong>

                        under the index

                        <strong>
                            <?= htmlspecialchars(
                                $name,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </strong>

                        to the selected destination indices.

                        <hr>

                        <p>
                            Unsaved changes will be saved before cloning.
                        </p>

                        <p>
                            Cloned publication mappings can remain synchronized
                            with the source or be detached for independent editing.
                        </p>

                        <p class="mb-0">
                            <strong>Warning:</strong>
                            Existing selected tracks and publication keyword assignments
                            in the destination indices will be replaced.
                        </p>

                    </div>
                    <div
                        id="cloneModalStatus"
                        class="alert d-none"
                        role="status"
                        aria-live="polite"></div>
                    <div class="mb-3" id="cloneIndicesContainer">

                        <h6 class="mb-3">Select Destination Indices</h6>

                        <div class="row row-cols-1 row-cols-md-3 g-2">

                            <?php foreach ($listOfIndicies as $value) : ?>

                                <?php
                                // Exclude the current index.
                                if ((string) $value['indices_id'] === (string) $indices_id) {
                                    continue;
                                }

                                if (!$canEditPublicationIndex || !hasAccessWith(
                                    $Indices->canUserAccess($value['indices_id'], $_SESSION['username']),
                                    $indexWriteRoles
                                )) {
                                    continue;
                                }

                                $cloneIndexId = htmlspecialchars(
                                    (string) $value['indices_id'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                );

                                $cloneIndexName = htmlspecialchars(
                                    $value['name'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                );

                                $checkboxId = 'clonecb-' . $cloneIndexId;
                                ?>

                                <div class="col">
                                    <div class="form-check">

                                        <input
                                            class="form-check-input"
                                            type="checkbox"
                                            name="clone_indices[]"
                                            value="<?= $cloneIndexId ?>"
                                            id="<?= $checkboxId ?>">

                                        <label
                                            class="form-check-label"
                                            for="<?= $checkboxId ?>">
                                            <?= $cloneIndexId ?> - <?= $cloneIndexName ?>
                                        </label>

                                    </div>
                                </div>

                            <?php endforeach; ?>

                        </div>

                    </div>

                    <hr>

                    <div id="cloneManagementContainer">

                        <div class="d-flex justify-content-between
                                    align-items-center mb-3">

                            <h6 class="mb-0">Existing Clones</h6>

                            <button
                                type="button"
                                class="btn btn-outline-secondary btn-sm"
                                id="refreshClonesButton">
                                <i class="bi bi-arrow-clockwise"></i>
                                Refresh
                            </button>

                        </div>

                        <div id="cloneManagementList"
                            class="list-group">

                            <div class="text-muted">
                                No existing clones loaded.
                            </div>

                        </div>

                    </div>

                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="cloneConfirmButton" disabled>Confirm</button>
                    <button class="btn btn-primary d-none" id="submit-btn-load" type="button" disabled>
                        <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                        Loading...
                    </button>
                </div>
            </div>
        </div>
    </div>
    <!-- modal for cloner end -->


    <div
        class="modal fade"
        id="modalCloneSynchronization"
        tabindex="-1"
        data-bs-backdrop="static"
        data-bs-keyboard="false"
        aria-labelledby="modalCloneSynchronizationLabel"
        aria-hidden="true">
        <div class="modal-dialog
                    modal-dialog-centered
                    modal-dialog-scrollable
                    modal-lg">

            <div class="modal-content">

                <div class="modal-header">

                    <h4
                        class="modal-title"
                        id="modalCloneSynchronizationLabel">
                        Synchronize Cloned Publications
                    </h4>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Close"></button>

                </div>

                <div class="modal-body">

                    <div class="alert alert-info">

                        Changes have been saved to the source
                        publication.

                        Select whether the cloned publications
                        should remain synchronized or be detached
                        from the source.
                        <p class="small mb-0 mt-2">
                            Synchronization and detachment decisions are applied
                            together in a single transaction.
                        </p>
                    </div>

                    <div class="d-flex gap-2 mb-3">

                        <button
                            type="button"
                            class="btn btn-outline-primary btn-sm"
                            id="syncAllClones">
                            Synchronize All
                        </button>

                        <button
                            type="button"
                            class="btn btn-outline-secondary btn-sm"
                            id="detachAllClones">
                            Detach All
                        </button>

                    </div>

                    <div id="cloneSynchronizationList"
                        class="list-group">
                    </div>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-secondary"
                        data-bs-dismiss="modal">
                        Decide Later
                    </button>

                    <button
                        type="button"
                        class="btn btn-primary"
                        id="applyCloneSynchronization">
                        Apply Changes
                    </button>

                </div>

            </div>

        </div>

    </div>


    <!-- dragable and editable bootsttrap modal modal END-->
    <script>
        // the main html container for the publication
        const publicationContainer = document.querySelector(
            '#publication_container'
        );

        const keywordContainer = document.querySelector(
            '#keywordsContainer'
        );

        let publicationIndexId = <?= json_encode(
                                        (string) ($publicationIndex->publication_index_id ?? '')
                                    ) ?>;

        const publicationId = <?= json_encode(
                                    (string) $publication_id,
                                    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
                                ) ?>;

        const indicesId = <?= (int) $indices_id ?>;

        const indexerCsrfToken = <?= json_encode(
                                        $_SESSION['indexer_csrf_token']
                                    ) ?>;

        const publicationState = {
            hasUnsavedChanges: false,
            hasMappingChanges: false,
            pendingRequests: new Set(),
            requestFailed: false,

            isSaving: false,
            isCloning: false,
            isSynchronizing: false,

            mappingEditable: false,
            cloneStatusLoaded: false,
            isAttachedClone: false,

            savedSnapshot: null,
            cloneSync: null,
            cloneListLoading: false,
            cloneListLoaded: false,
            mappingRevision: <?= json_encode(
                                    isset($publicationIndex->publication_index_id)
                                        ? (string) ($publicationIndex->mapping_revision ?? '')
                                        : null
                                ) ?>,
        };

        let mutationQueue = Promise.resolve();

        const indexNames = <?= json_encode(
                                array_column($listOfIndicies, 'name', 'indices_id'),
                                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
                            ) ?>;

        // reference done once on loading
        const ALLTRACKIDS = [...document.querySelectorAll("track-span")].map(ele => ele.id);

        // these are for the track click handler when the select track is 
        let lastClickedTrack = "";

        let isShiftKeyDown = false;
        let isCtrlOrCmdKeyDown = false; // Can represent Control on Windows or Command on macOS


        window.addEventListener("keydown", (e) => {
            isShiftKeyDown = e.shiftKey;
            isCtrlOrCmdKeyDown = e.ctrlKey || e.metaKey; // Check for Control or Command key
        });

        window.addEventListener("keyup", (e) => {
            if (e.key === "Shift") {
                isShiftKeyDown = false;
            }
            if (e.key === "Control" || e.key === "Meta") { // Check for Control on Windows or Command on macOS
                isCtrlOrCmdKeyDown = false;
            }
        });


        function escapeRegExp(value) {
            if (typeof value !== 'string' || value.length === 0) return '';

            return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        }

        function parseJsonArray(value) {
            if (!value) return [];

            try {
                const parsedValue = JSON.parse(value);
                return Array.isArray(parsedValue) ? parsedValue : [];
            } catch (error) {
                console.error('Unable to parse JSON array.', error);
                return [];
            }
        }

        const revisionControlledActions = new Set([
            'addKeyword',
            'removeKeyword',
            'addKeywordMeta',
            'removeKeywordMeta',
            'update-publication',
            'createClones',
            'syncClones'
        ]);

        const revisionUpdatingActions = new Set([
            'addKeyword',
            'removeKeyword',
            'update-publication'
        ]);

        const isValidMappingRevision = (revision) =>
            typeof revision === 'string' &&
            /^(0|[1-9]\d*)$/.test(revision);

        const publicationRequest = async (data) => {
            const payload = {
                ...data
            };

            if (revisionControlledActions.has(payload.action)) {
                const revision = publicationState.mappingRevision;

                const initializing =
                    payload.action === 'update-publication' &&
                    !publicationIndexId;

                if (!initializing && !isValidMappingRevision(revision)) {
                    throw new Error(
                        'Invalid publication revision. Reload the editor.'
                    );
                }

                payload.expected_mapping_revision = revision;
            }

            if (payload.action === 'update-publication') {
                payload.publication_index_id =
                    publicationIndexId || null;
            }

            const response = await fetch('publication_ajax.php', {
                method: 'POST',
                credentials: 'same-origin',

                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': indexerCsrfToken
                },

                body: JSON.stringify(payload)
            });

            const responseText = await response.text();

            let result;

            try {
                result = JSON.parse(responseText);

            } catch (error) {
                publicationState.requestFailed = true;

                console.error(
                    'Invalid AJAX response:',
                    responseText
                );

                throw new Error(
                    'The server returned an invalid response.'
                );
            }

            if (response.status === 409) {
                publicationState.requestFailed = true;

                throw new Error(
                    result?.message ||
                    'The publication has changed. Reload the editor.'
                );
            }

            if (!response.ok || Number(result?.success) !== 1) {
                throw new Error(
                    result?.message ||
                    'The requested operation failed.'
                );
            }

            if (revisionUpdatingActions.has(payload.action)) {

                const revision = result.mapping_revision;

                if (!isValidMappingRevision(revision)) {
                    publicationState.requestFailed = true;

                    throw new Error(
                        'The server did not return a valid mapping revision. ' +
                        'Reload the editor before continuing.'
                    );
                }

                publicationState.mappingRevision = revision;
            }

            return result;
        };

        const updateCloneSyncState = (response) => {
            if (!response?.clone_sync) return;

            publicationState.cloneSync = response.clone_sync;

            publicationState.hasMappingChanges =
                response.clone_sync.requires_clone_sync === true;
        };


        const isPublicationBusy = () =>
            publicationState.isSaving ||
            publicationState.isCloning ||
            publicationState.isSynchronizing;

        const ajaxPost = (jsonData, callback = null) => {
            if (isPublicationBusy()) {
                spinnerRemove('keywords_tab');
                return Promise.resolve(null);
            }

            // Keep keyword and meta mutations in the order submitted.
            const request = mutationQueue.then(() => {
                    if (publicationState.requestFailed) {
                        throw new Error('A previous editor operation failed. Reload before continuing.');
                    }
                    return publicationRequest(jsonData);
                }).then(response => {
                    updateCloneSyncState(response);

                    if (typeof callback === 'function') {
                        callback(response);
                    }

                    return response;
                })
                .catch(error => {
                    publicationState.requestFailed = true;

                    console.error('Publication AJAX error:', error);

                    alert(error.message);

                    return null;
                })
                .finally(() => {
                    publicationState.pendingRequests.delete(request);

                    if (publicationState.pendingRequests.size === 0) {
                        spinnerRemove('keywords_tab');
                    }
                });

            mutationQueue = request;
            publicationState.pendingRequests.add(request);

            return request;
        };

        const waitForPendingRequests = async () => {
            while (publicationState.pendingRequests.size > 0) {
                await Promise.all(
                    [...publicationState.pendingRequests]
                );
            }

            if (publicationState.requestFailed) {
                throw new Error(
                    'A previous editor operation failed. ' +
                    'Verify your changes and reload the editor before continuing.'
                );
            }
        };


        const normalizeTracks = (value = '') => {
            return [...new Set(
                String(value)
                .split(',')
                .map(track => track.trim())
                .filter(Boolean)
            )].sort().join(',');
        };

        const getOptionalFieldAnswers = () => {
            return Array.from(
                document.querySelectorAll(
                    '#questions_tab input[type="radio"]:checked'
                ),
                element => ({
                    publication_id: publicationId,

                    indices_optional_field_id: element.id.split('-').pop(),

                    optional_field_value: element.value
                })
            );
        };

        const getPublicationSnapshot = () => ({
            tracks: document.getElementById('track')?.value ?? '',

            summary: document.getElementById('summary')?.value ?? '',

            notes: document.getElementById('notes')?.value ?? '',

            publicationStatus: document.getElementById('publication_status')?.value ||
                'Not Started',

            optionalFieldsArr: getOptionalFieldAnswers()
        });

        const serializePublicationSnapshot = (snapshot) => {
            return JSON.stringify({
                ...snapshot,

                tracks: normalizeTracks(snapshot.tracks),

                optionalFieldsArr: [...snapshot.optionalFieldsArr]
                    .sort((a, b) =>
                        Number(a.indices_optional_field_id) -
                        Number(b.indices_optional_field_id)
                    )
            });
        };

        const setSavedSnapshot = (
            snapshot = getPublicationSnapshot()
        ) => {
            publicationState.savedSnapshot =
                serializePublicationSnapshot(snapshot);

            publicationState.hasUnsavedChanges = false;
        };

        const hasUnsavedChanges = () => {
            if (publicationState.savedSnapshot === null) {
                return false;
            }

            publicationState.hasUnsavedChanges =
                serializePublicationSnapshot(
                    getPublicationSnapshot()
                ) !== publicationState.savedSnapshot;

            return publicationState.hasUnsavedChanges;
        };


        class KeywordHighlighter {

            static KeywordHighlighter = self;

            currKeywordId = '';
            currKeywordIdPointer = 0;
            currKeywordIdRef = [];

            constructor(node, ajaxP) {
                this.node = node;
                this.ajax = ajaxP;
                this.wrapperTag = 'k-word';
                this.attrWord = 'data-word';
                this.attrWordId = 'data-keyword-id';

                this._addKeyword = this._addKeyword.bind(this);
                this._removeKeyword = this._removeKeyword.bind(this);
                this.toggleVisibility = this.toggleVisibility.bind(this);
                this.selectKeywordHandler = this.selectKeywordHandler.bind(this);
                this.runRemoveKeyword = this.runRemoveKeyword.bind(this);
                this.highlightWords = this.highlightWords.bind(this);
                this.keywordAddResponseHandler = this.keywordAddResponseHandler.bind(this);
                this.keywordRemoveResponseHandler = this.keywordRemoveResponseHandler.bind(this);
            }

            initKeywords() {
                // we need to highlight those keyword from the master-keyword list


                // selects the keywords in the main document 
                const keywordBlock = document.querySelector('#keywordBlock');
                if (!keywordBlock || !this.node) return;

                const keyWords = parseJsonArray(keywordBlock.value).filter(
                    word => word &&
                    word.id != null &&
                    typeof word.value === 'string' &&
                    word.value.trim().length > 0
                );

                // orders the array by value length
                const orderedKeyValues = keyWords.sort(
                    (a, b) => String(b?.value ?? '').length - String(a?.value ?? '').length
                );


                orderedKeyValues.forEach(word => {
                    this.highlightWords([word]);
                });
            }

            keywordFocus(keywordId = null, navBarHeight = 61) {

                // Adjust this value as needed to position the element correctly in the viewport
                if (keywordId === null || !publicationContainer) return;

                const stickySub = document.getElementById('stickySub');
                const offset = (stickySub?.getBoundingClientRect().height ?? 259) + navBarHeight;

                const scrollInView = () => {

                    // console.log(Highlighter.currKeywordId, 'looking for me') 
                    const wordRefs = publicationContainer.querySelectorAll(`[data-keyword-id="${Highlighter.currKeywordId}"]`);
                    // console.log(`wordRefs length: ${wordRefs.length}`); // Check how many elements were found
                    if (wordRefs.length > 0) {
                        const pointer = this.currKeywordIdPointer % wordRefs.length;
                        // console.log(`pointer: ${pointer}`); // Check the calculated pointer value
                        const targetElement = wordRefs[pointer];
                        // console.log(targetElement); // Verify the target element
                        if (targetElement) { // Check if targetElement is not undefined
                            targetElement.classList.add('--current-hl');
                            const elementPosition = targetElement.getBoundingClientRect().top + window.pageYOffset;
                            const offsetPosition = elementPosition - offset;
                            window.scrollTo({
                                top: offsetPosition,
                                behavior: 'smooth'
                            });
                        } else {
                            console.error('Target element is undefined');
                        }
                    } else {
                        console.error('No elements found with the specified data-keyword-id');
                    }
                }

                if (this.currKeywordId != keywordId) {
                    this.currKeywordId = keywordId;
                    this.currKeywordIdPointer = 0;

                } else {
                    this.currKeywordIdPointer++;
                }

                scrollInView();

            }

            toggleVisibility(bool) {
                document.querySelectorAll('k-word').forEach((kWordElement) => {
                    if (typeof kWordElement.toggle === 'function') {
                        kWordElement.toggle(bool);
                    }
                });
            }

            highlightWords(words) {

                if (!this.node || !Array.isArray(words)) return;

                words.forEach(word => {
                    if (!word || word.id == null || typeof word.value !== 'string' || word.value.length === 0) return;

                    const regex = new RegExp(`\\b${escapeRegExp(word.value)}\\b`, 'giu');
                    const textNodes = this.getTextNodes(this.node).filter(
                        textNode => !textNode.parentElement?.closest(this.wrapperTag)
                    );
                    let foundMatch = false;

                    textNodes.forEach(textNode => {
                        const text = textNode.nodeValue ?? '';
                        const fragment = document.createDocumentFragment();
                        let lastIndex = 0;
                        let match;

                        regex.lastIndex = 0;
                        while ((match = regex.exec(text)) !== null) {
                            foundMatch = true;
                            fragment.append(document.createTextNode(text.slice(lastIndex, match.index)));

                            const wordNode = document.createElement(this.wrapperTag);
                            wordNode.setAttribute(this.attrWord, word.value.toLowerCase());
                            wordNode.setAttribute(this.attrWordId, word.id);
                            wordNode.textContent = match[0];
                            fragment.append(wordNode);

                            lastIndex = match.index + match[0].length;
                        }

                        if (lastIndex === 0) return;

                        fragment.append(document.createTextNode(text.slice(lastIndex)));
                        textNode.parentNode?.replaceChild(fragment, textNode);
                    });

                    if (foundMatch) {
                        document.getElementById(`chip-keyword-${word.id}`)?.classList.remove('--nf');
                    }
                });
            }

            // attempts to grab the word that was clicked then calls run add the keyword  
            _addKeyword(event) {

                // use event.target instead of e.target for consistency with event parameter name
                const s = window.getSelection();
                if (!s || s.rangeCount === 0 || !s.anchorNode || s.anchorNode.nodeType !== Node.TEXT_NODE) return;

                const range = s.getRangeAt(0);
                const node = s.anchorNode;

                // const nodemain = document.querySelector('#publication_container');

                const clickedWord = event.target;
                const wrapperTag = 'k-word';

                if (!(clickedWord instanceof Element)) return;

                // use early return instead of if statement with empty body
                if (clickedWord.tagName.toLowerCase() === wrapperTag) return;

                // check to see if text is pure
                const selectedHTML = range.cloneContents();
                const serializer = new XMLSerializer();
                const string = serializer.serializeToString(selectedHTML);
                const hasHtml = /<[^>]*>/g.test(string);

                if (hasHtml) {
                    alert("Illegal selection \nSelections Cannot Overlap Elements.");
                    s.removeAllRanges();
                    return;
                }

                // use a for loop instead of two while loops
                for (let startOffset = range.startOffset; startOffset !== 0; startOffset--) {
                    try {
                        range.setStart(node, startOffset - 1);
                    } catch (e) {
                        try {
                            range.setStart(node, startOffset);
                        } catch (error) {
                            console.log('invalid range - setStart')
                            return;
                        }
                    }

                    if (range.toString().search(/\s/) === 0) {
                        range.setStart(node, startOffset);
                        break;
                    }
                }

                for (let endOffset = range.endOffset; endOffset < node.length; endOffset++) {
                    try {
                        range.setEnd(node, endOffset + 1);
                    } catch (e) {
                        try {
                            range.setEnd(node, endOffset);
                        } catch (error) {
                            console.log('invalid range - setEnd')
                            return;
                        }
                    }

                    if (range.toString().search(/\s/) !== -1) {
                        range.setEnd(node, endOffset);
                        break;
                    }
                }

                const newWord = range.toString().trim().replace(/[,.;?!()]/g, '');

                if (newWord == '') return;
                s.removeAllRanges();

                // ajax add new word
                this.runAddKeyword(newWord)
            }

            // get the information from the clicked k-word element 
            _removeKeyword(event) {
                // const word = event.target.dataset.word;
                const wordId = event.target.dataset.keywordId;
                // check if keyword is locked
                if (!wordId) return;

                const keywordBlock = document.getElementById('keywordBlock');
                const isLocked = parseJsonArray(keywordBlock?.value)
                    .find(word => word.id == wordId)?.locked ?? false;

                if (isLocked) {
                    alert("This keyword is part of the master keyword list and cannot be removed here.");
                    return;
                }

                this.runRemoveKeyword(publicationIndexId, wordId)
            }


            runAddKeyword(newWord = null) {
                if (!publicationState.mappingEditable || isPublicationBusy()) return;

                const addKeywordsInput = document.querySelector('#addkeywords');
                if (!addKeywordsInput && newWord === null) return;

                const action = 'addKeyword';
                const publication_index_id = publicationIndexId;
                // what action to take
                const newKeyWord = String(newWord === null ? addKeywordsInput.value : newWord).trim();
                const jsonData = {
                    action,
                    publication_index_id,
                    newKeyWord
                };

                if (!jsonData.newKeyWord) return;

                spinnerAdd('keywords_tab');

                const typedInput = newWord === null ? addKeywordsInput?.value ?? '' : '';
                if (newWord === null && addKeywordsInput) addKeywordsInput.value = '';
                return this.ajax(jsonData, this.keywordAddResponseHandler).then(response => {
                    if (!response && typedInput && addKeywordsInput && !addKeywordsInput.value) {
                        addKeywordsInput.value = typedInput;
                    }
                    return response;
                });
            }


            /**
             * takes a json response loops through it and adds the response to the meta-keyword container
             * @response json
             */
            keywordAddResponseHandler(response) {

                // Assuming attachEvent is defined elsewhere and correctly attaches events
                const keywordBlock = document.getElementById('keywordBlock');
                const responseKeywords = Array.isArray(response?.keywords) ? response.keywords : [];
                const keywordsContainer = document.getElementById("keywordChips");
                if (!keywordBlock || !keywordsContainer || responseKeywords.length === 0) return;

                let keywords = parseJsonArray(keywordBlock.value);

                const existingIds = new Set(keywords.map(word => String(word.id)));
                responseKeywords.forEach(word => {
                    if (!existingIds.has(String(word.id))) {
                        keywords.push(word);
                        existingIds.add(String(word.id));
                    }
                });
                keywordBlock.value = JSON.stringify(keywords);

                const newKeywordChips = document.createDocumentFragment();

                // Json to HTML mapping
                responseKeywords.forEach((item) => {
                    // Skip if the chip already exists
                    if (!item?.id || typeof item.value !== 'string' || document.getElementById(`chip-keyword-${item.id}`)) {
                        return;
                    }

                    const keywordChip = document.createElement('div');
                    keywordChip.className = 'chip new-meta';
                    keywordChip.id = `chip-keyword-${item.id}`;
                    keywordChip.dataset.chipVal = item.value;

                    const metaControl = document.createElement('i');
                    metaControl.className = 'bi bi-menu-button-wide-fill meta-control';
                    metaControl.dataset.keywordId = item.id;
                    metaControl.dataset.selectedMeta = '';

                    const wordJump = document.createElement('span');
                    wordJump.className = 'word-jump';
                    wordJump.textContent = item.value;

                    const closeButton = document.createElement('span');
                    closeButton.className = 'closebtn';
                    closeButton.dataset.publicationIndexId = response.publication_index_id ?? '';
                    closeButton.dataset.keywordId = item.id;
                    closeButton.innerHTML = '&times;';

                    keywordChip.append(metaControl, wordJump, closeButton);
                    newKeywordChips.append(keywordChip);
                });

                keywordsContainer.prepend(newKeywordChips);

                // Attach click events to close buttons and meta-controls
                document.querySelectorAll("#keywordsContainer .new-meta").forEach(keywordChip => {
                    // Remove the 'new-meta' class to mark it as initialized
                    keywordChip.classList.remove('new-meta');

                    // check to see if word exists on the page if not add --nf class to gray out the chip
                    const chipValue = keywordChip.dataset.chipVal?.toLowerCase();
                    const wordOnPage = chipValue ?
                        publicationContainer?.querySelector(`[data-word-val="${CSS.escape(chipValue)}"]`) :
                        null;
                    if (!wordOnPage) {
                        keywordChip.classList.add("--nf");
                    }

                    // attach meta menu listner 
                    const metaControl = keywordChip.querySelector('.meta-control');
                    if (metaControl) {
                        attachEvent(metaControl, "click", openMetaUI);
                    }

                    // Directly attach an event listener to the close button
                    const closeButton = keywordChip.querySelector('.closebtn');
                    if (closeButton) {
                        closeButton.addEventListener('click', function(event) {
                            // TODO ref to inti object should be singleton 
                            Highlighter.runRemoveKeyword(this.getAttribute('data-publication-index-id'), this.getAttribute('data-keyword-id'));
                        });
                    }
                });

                // order value from the response rs ensures correct highlighting 
                const orderedKeyValues = [...responseKeywords].sort(
                    (a, b) => String(b?.value ?? '').length - String(a?.value ?? '').length
                );

                // highlight keywords on page
                orderedKeyValues.forEach(word => {
                    this.highlightWords([word]);
                });

            }

            selectKeywordHandler(event) {

                // check if tracks are visible
                if (!showSelectedKeywords()) {
                    const keywordsShow = document.getElementById('keywords-show');
                    if (keywordsShow) keywordsShow.checked = true;
                    this.toggleVisibility(true)
                    return;
                }

                if (!(event.target instanceof Element)) return;

                if (event.target.tagName.toLowerCase() == this.wrapperTag) {
                    this._removeKeyword(event);
                } else {
                    this._addKeyword(event);
                }
            }

            // returns a list of all text nodes from the main container
            getTextNodes(node) {
                const textNodes = [];

                function getTextNodesHelper(node) {
                    if (!node) return;

                    if (node.nodeType === Node.TEXT_NODE) {
                        textNodes.push(node);
                    } else {
                        const childNodes = node.childNodes;
                        for (let i = 0; i < childNodes.length; i++) {
                            getTextNodesHelper(childNodes[i]);
                        }
                    }
                }

                getTextNodesHelper(node);
                return textNodes;
            }

            keywordRemoveResponseHandler(response) {

                const keyword_id = response?.keyword_id;
                if (!keyword_id) return;

                // remove json reference
                const keywordBlock = document.querySelector('#keywordBlock');
                if (!keywordBlock) return;

                const keyVals = parseJsonArray(keywordBlock.value)
                    .filter(word => String(word.id) !== String(keyword_id));
                keywordBlock.value = JSON.stringify(keyVals);

                // removes gray chip
                const keyword = document.querySelector(`#chip-keyword-${keyword_id}`)
                keyword?.remove();

                // removes k-word
                const wordNodes = publicationContainer?.querySelectorAll(`k-word[data-keyword-id="${CSS.escape(String(keyword_id))}"]`) ?? [];
                wordNodes.forEach(wordNode => {
                    const textNode = document.createTextNode(wordNode.textContent);
                    const parentNode = wordNode.parentNode;
                    parentNode?.replaceChild(textNode, wordNode);
                    parentNode?.normalize();
                });
            }

            // removes keyword refenrence from publication 
            runRemoveKeyword(publication_index_id, keyword_id) {
                if (!publicationState.mappingEditable || isPublicationBusy()) return;
                const word = parseJsonArray(document.getElementById('keywordBlock')?.value)
                    .find(item => String(item.id) === String(keyword_id));
                if (word?.locked) return;
                const action = 'removeKeyword';
                const jsonData = {
                    action,
                    publication_index_id,
                    keyword_id
                };
                this.ajax(jsonData, this.keywordRemoveResponseHandler);
            }
        }

        const Highlighter = new KeywordHighlighter(publicationContainer, ajaxPost)
        if (publicationContainer) Highlighter.initKeywords();
    </script>
    <script>
        // radio buttons that select the function to be used
        const radios = document.querySelectorAll('input[name="activeState"]')

        // array of event listeners stored as objects
        let eventListeners = [];

        const showTrackNumbers = () => document.querySelector('#toggle-visability')?.checked ?? false;
        const showSelectedTracks = () => document.querySelector('#tracks-show')?.checked ?? false;
        const showSelectedKeywords = () => document.querySelector('#keywords-show')?.checked ?? false;
        const selectedAction = () => document.querySelector('input[name = "activeState"]:checked')?.value ?? 'selectOff';


        // eventListeners is a global that holds all event listeners
        function removeAllListeners() {
            for (let {
                    node,
                    event,
                    handler
                }
                of eventListeners) {
                node.removeEventListener(event, handler);
            }
            eventListeners = [];
        }

        function addListener(node, event, handler) {
            if (!(node instanceof EventTarget) || typeof handler !== 'function') return;

            node.addEventListener(event, handler);
            eventListeners.push({
                node,
                event,
                handler
            });
        }

        //Allows the user to select or not select text
        function toggleContainerClass(cssClass = "") {

            if (!publicationContainer) return; // Guard clause if publicationContainer is not defined

            // removes all css from 
            const isSelectTextDisabled = publicationContainer.className = "";

            if (cssClass != "") {
                publicationContainer?.classList.add(cssClass);
            }
        }


        // attach radio on change listeners
        for (const radio of radios) {
            radio.onclick = (e) => {
                removeAllListeners();
                toggleContainerClass();
                switch (e.target.value) {
                    case 'selectTracks':
                        addListener(publicationContainer, 'click', trackSelectHandler);
                        // disable select
                        toggleContainerClass('text-select-active');
                        break;
                    case 'selectKeywords':

                        addListener(publicationContainer, 'click', Highlighter.selectKeywordHandler);
                        toggleContainerClass('keyword-select-active');
                        break;
                    default:
                        break;
                }

            }
        }
    </script>
    <script src="./../assets/js/enumeration-toggle.js"></script>
    <script>
        /**
         * Updates the color of the dropdown based on the selected option
         */
        const updateDropdownColor = () => {
            const select = document.getElementById('publication_status');
            if (!(select instanceof HTMLSelectElement) || select.selectedIndex < 0) return;

            const selectedOption = select.options[select.selectedIndex];
            select.className = selectedOption.className + ' form-select';
        }

        /** 
         * filters keyword values based on input case 
         * Hides or shows keywords
         */
        const filterKeywordsHandler = (e) => {
            const filter = e?.value ?? '';
            const chips = [
                ...document.querySelectorAll('#keywordChips div.chip')
            ]
            // console.log(chips)
            chips.forEach((element) => {
                // element.dataset.chipVal
                if (!element.dataset.chipVal?.trim().startsWith(filter)) {
                    element.classList.add("d-none")
                } else {
                    element.classList.remove("d-none")
                }
            })
        }

        /**
         * turns on the ability to set MetaData
         */
        const showMetaHandler = (checkbox) => {

            if (!(checkbox instanceof HTMLInputElement)) return;

            if (!checkbox.checked) {

                for (const sheet of document.styleSheets) {
                    if (sheet.title === 'metaCss') {
                        // return sheet;
                        replaceStyleRule(sheet, 0, "[class*=sub-meta-] { display:none}");
                    }
                }

            } else {
                for (const sheet of document.styleSheets) {
                    if (sheet.title === 'metaCss') {
                        // return sheet;
                        replaceStyleRule(sheet, 0, "[class*=sub-meta-] { display:block}");
                    }
                }
            }
        }

        /**
         * Shows keywords that are in the publication only 
         */
        const filterReferenceKeywordHandler = (checkbox) => {

            if (!(checkbox instanceof HTMLInputElement)) return;

            const notFoundKeywords = document.querySelectorAll('.--nf');
            if (!checkbox.checked) {
                notFoundKeywords.forEach((ele) => ele.classList?.add("d-none"));
            } else {
                notFoundKeywords.forEach((ele) => ele.classList?.remove("d-none"));
            }

        }

        /**
         * Toggles only the keywords that have meta data associated with them
         */
        const filterMetaOnlyHandler = (checkbox) => {

            if (!(checkbox instanceof HTMLInputElement)) return;

            if (!checkbox.checked) {

                for (const sheet of document.styleSheets) {
                    if (sheet.title === 'metaCss') {
                        // return sheet;
                        replaceStyleRule(sheet, 1, ".chip:not(:has(li)){ display: none;}");
                    }
                }

            } else {
                for (const sheet of document.styleSheets) {
                    if (sheet.title === 'metaCss') {
                        // return sheet;
                        replaceStyleRule(sheet, 1, ".chip:not(:has(li)){ display: inline-block;}");
                    }
                }
            }
        }

        const replaceStyleRule = (sheet, index, rule) => {
            try {
                if (sheet.cssRules.length > index) sheet.deleteRule(index);
                sheet.insertRule(rule, Math.min(index, sheet.cssRules.length));
            } catch (error) {
                console.error('Unable to update display rule.', error);
            }
        };

        /**
         * Closes the modal
         */
        const closeModal = () => {
            $("#dragable_modal .modal-dialog").hide();
        }

        $("#edit_row_btn").click(function() {
            $("#dragable_modal .modal-dialog").show();
            // reset modal if it isn't visible
            if (!$(".modal.in").length) {
                $("#dragable_modal .modal-dialog").css({
                    top: 80,
                    left: 320
                });
            }
            $("#dragable_modal .modal-dialog").draggable({
                cursor: "move",
                // appendTo: "body",
                handle: ".dragable_touch",
                containment: "body",
                stop: function(event, ui) {
                    if (!isInViewport(this, [0, -300, -300, 0])) {
                        $(this).css({
                            top: 80,
                            left: 320,
                        });
                    }
                }
            });
        });

        const cloneModal = document.getElementById('modalCloner');

        const cloneIndicesContainer = document.getElementById(
            'cloneIndicesContainer'
        );

        const cloneConfirmButton = document.getElementById(
            'cloneConfirmButton'
        );

        const cloneLoadingButton = document.getElementById(
            'submit-btn-load'
        );

        const cloneManagementList = document.getElementById(
            'cloneManagementList'
        );

        const refreshClonesButton = document.getElementById(
            'refreshClonesButton'
        );

        const getSelectedCloneIndices = () => {
            return Array.from(
                cloneIndicesContainer?.querySelectorAll(
                    'input[name="clone_indices[]"]:checked:not(:disabled)'
                ) ?? [],
                checkbox => Number(checkbox.value)
            );
        };

        const updateCloneConfirmButton = () => {
            if (!cloneConfirmButton) return;

            const selectedCount =
                getSelectedCloneIndices().length;

            cloneConfirmButton.disabled =
                selectedCount === 0 ||
                isPublicationBusy() ||
                !publicationState.cloneStatusLoaded ||
                !publicationState.cloneListLoaded ||
                publicationState.cloneListLoading ||
                !publicationState.mappingEditable ||
                !publicationIndexId;

            cloneConfirmButton.textContent =
                selectedCount === 0 ?
                'Confirm' :
                `Clone to ${selectedCount} ${
                        selectedCount === 1 ? 'Index' : 'Indices'
                    }`;
        };

        const setCloneLoading = (loading) => {
            cloneConfirmButton?.classList.toggle(
                'd-none',
                loading
            );

            cloneLoadingButton?.classList.toggle(
                'd-none',
                !loading
            );

            cloneModal?.querySelectorAll(
                '[data-bs-dismiss="modal"]'
            ).forEach(button => {
                button.disabled = loading;
            });

            if (refreshClonesButton) {
                refreshClonesButton.disabled = loading || publicationState.cloneListLoading;
            }

            updateCloneConfirmButton();
        };

        const updateCloneDestinationOptions = (clones = []) => {
            const existingIndices = new Set(
                clones.map(clone => Number(clone.indices_id))
            );

            cloneIndicesContainer?.querySelectorAll(
                'input[name="clone_indices[]"]'
            ).forEach(checkbox => {
                checkbox.disabled = existingIndices.has(
                    Number(checkbox.value)
                );

                if (checkbox.disabled) {
                    checkbox.checked = false;
                }

                const label = checkbox.nextElementSibling;

                if (label) {
                    label.classList.toggle(
                        'text-muted',
                        checkbox.disabled
                    );
                }
            });

            updateCloneConfirmButton();
        };


        const loadExistingClones = async () => {
            if (publicationState.cloneListLoading) return [];
            publicationState.cloneListLoading = true;
            publicationState.cloneListLoaded = false;
            updateCloneConfirmButton();
            if (refreshClonesButton) refreshClonesButton.disabled = true;

            try {
                if (!publicationIndexId) {
                    if (cloneManagementList) cloneManagementList.textContent = 'Initialize the editor before creating clones.';
                    return [];
                }

                await waitForPendingRequests();
                const response = await publicationRequest({
                    action: 'getClones',
                    source_publication_index_id: Number(publicationIndexId)
                });
                updateCloneSyncState(response);
                const clones = response.clone_sync?.clones ?? [];
                renderExistingClones(clones);
                publicationState.cloneListLoaded = true;
                updateCloneDestinationOptions(clones);
                return clones;
            } catch (error) {
                if (cloneManagementList) cloneManagementList.textContent = 'Unable to retrieve existing clones. Click Refresh to retry.';
                throw error;
            } finally {
                publicationState.cloneListLoading = false;
                if (refreshClonesButton) refreshClonesButton.disabled = isPublicationBusy();
                updateCloneConfirmButton();
            }
        };

        const getCloneStatusLabel = (status) => {
            const labels = {
                in_sync: 'In sync',
                out_of_sync: 'Out of sync',
                detached: 'Detached'
            };

            return labels[status] ?? 'Unknown';
        };

        const renderExistingClones = (clones = []) => {
            if (!cloneManagementList) return;

            cloneManagementList.replaceChildren();

            if (clones.length === 0) {
                const empty = document.createElement('div');

                empty.className = 'text-muted';
                empty.textContent = 'No existing clones.';

                cloneManagementList.append(empty);

                return;
            }

            clones.forEach(clone => {
                const row = document.createElement('div');

                row.className =
                    'list-group-item d-flex ' +
                    'justify-content-between align-items-center gap-2';

                const information = document.createElement('div');

                const title = document.createElement('strong');

                title.textContent =
                    indexNames[clone.indices_id] ??
                    `Index ${clone.indices_id}`;

                const status = document.createElement('div');

                const statusColors = {
                    in_sync: 'text-success',
                    out_of_sync: 'text-warning',
                    detached: 'text-secondary'
                };

                status.className =
                    `small ${statusColors[clone.sync_status] ?? ''}`;

                status.textContent = getCloneStatusLabel(
                    clone.sync_status
                );

                information.append(title, status);

                const controls = document.createElement('div');

                controls.className = 'btn-group btn-group-sm';

                if (clone.sync_status === 'out_of_sync') {
                    controls.append(
                        createCloneActionButton(
                            'Synchronize',
                            'btn-outline-primary',
                            () => synchronizeExistingClone(clone)
                        )
                    );
                }

                if (clone.sync_status !== 'detached') {
                    controls.append(
                        createCloneActionButton(
                            'Detach',
                            'btn-outline-secondary',
                            () => detachExistingClone(clone)
                        )
                    );
                }

                if (clone.sync_status !== 'detached') {
                    controls.append(
                        createCloneActionButton(
                            'Delete',
                            'btn-outline-danger',
                            () => deleteExistingClone(clone)
                        )
                    );
                }

                row.append(information, controls);

                cloneManagementList.append(row);
            });
        };

        const createCloneActionButton = (
            text,
            className,
            handler
        ) => {
            const button = document.createElement('button');

            button.type = 'button';
            button.className = `btn ${className}`;
            button.textContent = text;

            button.addEventListener('click', handler);

            return button;
        };


        const createClones = async () => {
            if (isPublicationBusy() || publicationState.cloneListLoading || !publicationState.cloneListLoaded) return;

            if (!publicationState.mappingEditable) return;

            const destinationIndices =
                getSelectedCloneIndices();

            if (destinationIndices.length === 0) return;

            if (
                document.getElementById('addkeywords')
                ?.value.trim()
            ) {
                alert(
                    'Please add or clear the pending keyword ' +
                    'input before cloning.'
                );

                return;
            }

            publicationState.isCloning = true;
            let remainingSync = null;

            setCloneLoading(true);

            try {
                await waitForPendingRequests();

                if (hasUnsavedChanges()) {
                    await savePublication();
                }

                if (hasUnsavedChanges()) {
                    throw new Error(
                        'The publication still contains unsaved changes.'
                    );
                }

                if (!publicationIndexId) {
                    throw new Error(
                        'Initialize the publication index before cloning.'
                    );
                }

                const response = await publicationRequest({
                    action: 'createClones',

                    source_publication_index_id: Number(publicationIndexId),

                    destination_indices_ids: destinationIndices
                });

                updateCloneSyncState(response);

                const clones =
                    response.clone_sync?.clones ?? [];

                renderExistingClones(clones);
                updateCloneDestinationOptions(clones);
                remainingSync = response.clone_sync;

                alert(
                    `${response.clones?.length ?? destinationIndices.length} ` +
                    'publication clone(s) created successfully.'
                );

            } catch (error) {
                console.error('Clone creation failed:', error);

                alert(error.message);

            } finally {
                publicationState.isCloning = false;
                setCloneLoading(false);
                if (remainingSync?.requires_clone_sync && cloneModal) {
                    cloneModal.addEventListener('hidden.bs.modal', () => {
                        showCloneSynchronizationModal(remainingSync);
                    }, {
                        once: true
                    });
                    bootstrap.Modal.getOrCreateInstance(cloneModal).hide();
                }
            }
        };


        const synchronizeExistingClone = async (clone) => {
            if (isPublicationBusy() || publicationState.cloneListLoading) return;
            if (document.getElementById('addkeywords')?.value.trim()) {
                alert('Please add or clear the pending keyword input before synchronizing.');
                return;
            }

            if (!confirm(
                    'Synchronize this clone with the current source?'
                )) {
                return;
            }

            publicationState.isSynchronizing = true;

            setCloneLoading(true);

            try {
                await waitForPendingRequests();

                if (hasUnsavedChanges()) {
                    await savePublication();
                }

                if (hasUnsavedChanges()) {
                    throw new Error(
                        'Save all source changes before synchronizing.'
                    );
                }

                const response = await publicationRequest({
                    action: 'syncClones',

                    source_publication_index_id: Number(publicationIndexId),

                    cloned_publication_index_ids: [
                        Number(clone.cloned_publication_index_id)
                    ]
                });

                updateCloneSyncState(response);

                await loadExistingClones();

            } catch (error) {
                console.error('Synchronization failed:', error);

                alert(error.message);

            } finally {
                publicationState.isSynchronizing = false;

                setCloneLoading(false);
            }
        };


        const detachExistingClone = async (clone) => {
            if (isPublicationBusy() || publicationState.cloneListLoading) return;

            if (!confirm(
                    'Detach this clone from its source?\n\n' +
                    'Existing tracks, keywords and metas will be retained. ' +
                    'Future source changes will no longer affect this clone.'
                )) {
                return;
            }

            publicationState.isSynchronizing = true;

            setCloneLoading(true);

            try {
                await waitForPendingRequests();

                const response = await publicationRequest({
                    action: 'detachClone',

                    source_publication_index_id: Number(publicationIndexId),

                    cloned_publication_index_id: Number(clone.cloned_publication_index_id)
                });

                updateCloneSyncState(response);

                await loadExistingClones();

            } catch (error) {
                console.error('Clone detachment failed:', error);

                alert(error.message);

            } finally {
                publicationState.isSynchronizing = false;

                setCloneLoading(false);
            }
        };

        const deleteExistingClone = async (clone) => {
            if (
                isPublicationBusy() ||
                publicationState.cloneListLoading
            ) {
                return;
            }

            if (clone.sync_status === 'detached') {
                alert(
                    'Detached clones must be managed independently.'
                );

                return;
            }

            const indexName =
                indexNames[clone.indices_id] ??
                `Index ${clone.indices_id}`;

            const confirmed = confirm(
                'PERMANENTLY DELETE CLONE?\n\n' +

                `Publication: ${publicationId}\n` +
                `Destination: ${indexName}\n\n` +

                'This will permanently remove the destination:\n\n' +

                '• Selected tracks\n' +
                '• Publication keyword assignments\n' +
                '• Meta associations\n' +
                '• Notes and summary\n' +
                '• Yes or No answers\n' +
                '• Publication-index cache\n' +
                '• Clone relationship\n\n' +

                'The source publication will not be affected.\n\n' +

                'Use Detach instead if you want to preserve the data.\n\n' +

                'This action cannot be undone.'
            );

            if (!confirmed) return;

            publicationState.isSynchronizing = true;

            setCloneLoading(true);

            try {
                await waitForPendingRequests();

                const response = await publicationRequest({
                    action: 'deleteClone',

                    source_publication_index_id: Number(publicationIndexId),

                    cloned_publication_index_id: Number(clone.cloned_publication_index_id),

                    confirm_delete: true
                });

                updateCloneSyncState(response);

                const clones =
                    response.clone_sync?.clones ?? [];

                renderExistingClones(clones);
                updateCloneDestinationOptions(clones);

                alert(
                    `The publication clone in "${indexName}" ` +
                    'has been deleted.'
                );

            } catch (error) {
                console.error('Clone deletion failed:', error);

                alert(error.message);

            } finally {
                publicationState.isSynchronizing = false;

                setCloneLoading(false);
            }
        };

        /**
         * offSets[top, right, bottom, left]
         */
        const isInViewport = function(elem, offSets = [0, 0, 0, 0]) {

            if (!(elem instanceof Element)) return false;

            const bounding = elem.getBoundingClientRect();
            return (
                bounding.top + offSets[0] >= 0 &&
                bounding.right + offSets[1] <= (window.innerWidth || document.documentElement.clientWidth) &&
                (bounding.bottom + offSets[2]) <= (window.innerHeight || document.documentElement.clientHeight) &&
                bounding.left + offSets[3] >= 0
            );
        };


        const bubbler = (ele) => {
            let currentElement = ele instanceof Element ? ele : ele?.parentElement;

            while (currentElement && currentElement !== publicationContainer) {
                const trackIds = currentElement.id?.match(/track_\d+_\d+-(?:en|de)/g);
                if (trackIds) return trackIds;
                currentElement = currentElement.parentElement;
            }

            return false;
        }

        const tracksHighlighter = (action = true) => {

            // get the tracks in from the input box
            const tracks = document.getElementById('track')?.value ?? '';
            if (!tracks) return;
            const tracksArr = tracks.split(',');

            if (action) {
                tracksArr.forEach((item) => {
                    try {
                        let engTxt = document.getElementById(`${item}en`);
                        let gerTxt = document.getElementById(`${item}de`);
                        engTxt?.classList.add('highlighter');
                        gerTxt?.classList.add('highlighter');
                    } catch (error) {
                        console.log(`${item} does not seem to be present `, error)
                    }
                })
            } else {
                Array.from(document.querySelectorAll('.highlighter')).forEach(
                    (el) => el.classList.remove('highlighter')
                );
            }
        }

        const trackRemove = (track) => {
            const trackInput = document.getElementById('track');
            if (!trackInput) return;

            let sentence = trackInput.value;
            let sentenceNew = sentence.replace(track, '');
            const rtnStr = sentenceNew.replace(/^[,]/, '').replace(/[,]+/g, ',')
            // sentenceNew = sentenceNew.match(/^[.,:!?]/) == true ? sentence :  ;
            trackInput.value = rtnStr;
        }

        const trackAdd = (track) => {
            const trackInput = document.getElementById('track');
            if (!trackInput) return;

            let sentence = trackInput.value;
            if (sentence.trim().length <= 1) {
                trackInput.value = track;
            } else {
                trackInput.value = (sentence + ',' + track).replace(/[,]+/g, ',');
            }
        }

        const trackSelectHandler = (e) => {
            if (!publicationState.mappingEditable || isPublicationBusy()) return;

            // check if tracks are visible
            if (!showSelectedTracks()) {
                const tracksShow = document.getElementById('tracks-show');
                if (tracksShow) tracksShow.checked = true;
                tracksHighlighter(true)
                return;
            }

            let tracks = [];
            let tracksLang = ['en', 'de']; // something that should be dynamic
            let tempId = bubbler(e.target); // on clicking the element bubbles up to where the track id is
            if (!tempId) return; // if not found escape
            // get the root track
            let track = tempId[0].slice(0, -2);
            // check if shift is down 
            if (isShiftKeyDown && lastClickedTrack != '' && (lastClickedTrack != track)) {

                const selectDirection = +lastClickedTrack.slice(6, -1).replace("_", ".") >
                    +track.slice(6, -1).replace("_", ".") ? "down" : "up";
                // what direction will we go in up or down?

                let [startValue, endValue] = selectDirection == 'down' ? [track, lastClickedTrack] : [lastClickedTrack, track];

                const startIndex = ALLTRACKIDS.indexOf(startValue + tracksLang[0]);
                const endIndex = ALLTRACKIDS.indexOf(endValue + tracksLang[0]);

                if (startIndex < 0 || endIndex < 0) return;

                for (let i = startIndex; i <= endIndex; i++) {
                    let trackPush = ALLTRACKIDS[i]?.slice(0, -2);
                    if (!trackPush) continue;
                    tracks.push(trackPush);
                }

            } else {
                tracks.push(track);
            }

            // these will be the action needed
            const uniqueTracks = [...new Set(tracks)];

            // determine what we are going to do based on the lastClickedTrack value
            // this will do the opposite of its current state ie toggle highlighter
            let isHighlighted = document.getElementById(`${uniqueTracks[0]}${tracksLang[0]}`)?.classList.contains('highlighter');

            // this will do the same as the first track that was clicked for multiple updates
            if (tracks.length > 1) {
                isHighlighted = !document.getElementById(`${lastClickedTrack}${tracksLang[0]}`)?.classList.contains('highlighter');
            }

            // console.log(isHighlighted, "isHighlighted")     
            if (isHighlighted === true) {
                for (let i = 0; i < uniqueTracks.length; i++) {
                    tracksLang.forEach(lang => {
                        document.getElementById(`${uniqueTracks[i]}${lang}`)?.classList.remove('highlighter');
                    })
                    trackRemove(uniqueTracks[i]);
                }
            } else {
                for (let i = 0; i < uniqueTracks.length; i++) {
                    tracksLang.forEach(lang => {
                        document.getElementById(`${uniqueTracks[i]}${lang}`)?.classList.add('highlighter');
                    })
                    trackAdd(uniqueTracks[i]);
                }
            }

            // clean up last track Clicked
            lastClickedTrack = track;
        }


        function getAbsPosition(element) {
            if (!(element instanceof HTMLElement)) return null;

            const xPos = element.offsetLeft;
            const yPos = element.offsetTop + element.offsetHeight;
            return {
                x: xPos,
                y: yPos
            };
        }

        /**
         * Attaches an event listener to an element if it doesn't already have one for that event.
         * This prevents adding the same event listener multiple times to an element.
         *
         * @param {HTMLElement} element - The DOM element to which the event listener will be attached.
         * @param {string} eventName - The name of the event to listen for (e.g., 'click', 'mouseover').
         * @param {Function} callback - The function to be called when the event is triggered.
         * @param {Event} event - The event object that will be passed to the callback function. 
         *                        This parameter is not used in the function definition and 
         *                        could be removed to avoid confusion.
         */
        const attachEvent = (element, eventName, callback) => {
            if (element && eventName && typeof callback === 'function' && element.getAttribute("listener") !== "true") {
                element.setAttribute("listener", "true");
                element.addEventListener(eventName, (event) => {
                    callback(event);
                });
            }
        };

        const openMetaUI = (e) => {
            const metaControl = e.currentTarget;
            const metaContainer = document.getElementById('meta-checkboxes');
            if (!(metaControl instanceof HTMLElement) || !metaContainer) return;

            const selectedMetas = (metaControl.dataset.selectedMeta ?? '').split(',').filter(Boolean);
            const metaCheckboxes = metaContainer.getElementsByTagName("input");

            // get scroll offset ??? if we ever want to add the drag modal back
            // const scrollPosMetaContainer = document.querySelector('#dragable_modal .modal-body');

            // move to correct position
            const pos = getAbsPosition(metaControl);
            if (!pos) return;

            // metaContainer.style.top = `${pos.y + scrollPosMetaContainer.scrollTop}px`;
            metaContainer.style.top = `${pos.y}px`;
            metaContainer.style.left = `${pos.x}px`;
            metaContainer.style.zIndex = 1000;
            metaContainer.dataset.keywordId = metaControl.dataset.keywordId ?? '';

            // reset all check boxes
            for (let i = 0; i < metaCheckboxes.length; i++) {
                metaCheckboxes[i].checked = false;
            }

            // make visible
            if (metaContainer.classList.contains('hide-disp')) {
                metaContainer.classList.remove('hide-disp');
            }

            // set selected check boxes
            selectedMetas.forEach(meta => {
                const checkbox = document.getElementById(`meta_${meta}`);
                if (checkbox) checkbox.checked = true;
            });

            // stop from being highlighted
            e.stopPropagation();
        }

        const metaSelect = document.querySelectorAll('.meta-control');

        metaSelect.forEach(mBox => {
            attachEvent(mBox, "click", openMetaUI)
        })

        /**
         * attaches a listener that closes the metacheck box
         */
        document.addEventListener('click', function(e) {
            const target = e.target;
            const metaContainer = document.getElementById("meta-checkboxes");
            if (metaContainer && !metaContainer.contains(target) && !metaContainer.classList.contains('hide-disp')) {
                metaContainer.classList.add('hide-disp');
            }

            // remove any focused word
            document.querySelectorAll('.--current-hl').forEach(element => {
                element.classList.remove('--current-hl');
            });

            // attach word jump here
            if (target instanceof Element && target.classList.contains('word-jump')) {
                // get the word keyword id
                const keywordChipId = target.parentElement?.id ?? '';
                let keywordId = keywordChipId.split("-").pop();
                if (keywordId) Highlighter.keywordFocus(keywordId);
            }
        })

        const addKeywordsInput = document.getElementById('addkeywords');
        addKeywordsInput?.addEventListener('keydown', function(e) {
            e.stopPropagation();
            if (e.key === 'Enter') {
                e.preventDefault();
                Highlighter.runAddKeyword();
            }
        });


        const spinnerRemove = (location) => {

            const container = document.getElementById(location);
            container?.querySelector('#spinnerSpan')?.remove();

        }

        const spinnerAdd = (location) => {

            const container = document.getElementById(location);
            if (!container || container.querySelector('#spinnerSpan')) return;

            const node = document.createElement('span');
            const shadow = node.attachShadow({
                mode: 'open'
            });
            node.setAttribute('id', 'spinnerSpan')
            container.prepend(node);

            shadow.innerHTML = ` 
                            <link rel="stylesheet" type="text/css" href="/css/bootstrap/bootstrap.min.css">
                            <style>
                                .spinner-container {
                                    position: absolute;
                                    top: 0;
                                    left: 0;
                                    z-index: 1000;
                                    background-color: rgb(60 200 200 / 15%);
                                    height: 100%;
                                    width: 100%;
                                    display: table-cell;
                                    vertical-align: middle;
                                    pointer-events: all;                  
                                }
                                .spinner-ctr {
                                    position: absolute;
                                    margin: auto;
                                    top: 0;
                                    bottom: 0;
                                    left: 0;
                                    right: 0;
                                    font-size: large;
                                    color: blue;
                                }
                            </style>
                            <div class="text-center spinner-container" id="spinner">
                                <div class="spinner-border spinner-ctr" role="status">
                                    <span class="sr-only">Loading...</span>
                                </div>
                            </div>`;
            // sheet.adoptedStyleSheets= [...document.adoptedStyleSheets] 

        }

        const metaStage = (event) => {
            if (isPublicationBusy()) {
                if (event.currentTarget instanceof HTMLInputElement) {
                    event.currentTarget.checked = !event.currentTarget.checked;
                }

                return;
            }

            const publication_index_id = $('#meta-checkboxes').attr('data-publication-index-id');
            const publication_keyword_id = $('#meta-checkboxes').attr('data-keyword-id');
            const indices_keyword_meta_id = event.currentTarget.dataset.indicesKeywordMetaId;
            if (!publication_index_id || !publication_keyword_id || !indices_keyword_meta_id) return;

            const action = (event.currentTarget.checked) ? 'addKeywordMeta' : 'removeKeywordMeta';
            const jsonData = {
                action,
                publication_index_id,
                publication_keyword_id,
                indices_keyword_meta_id
            };
            const checkbox = event.currentTarget;
            const previousChecked = !checkbox.checked;
            checkbox.disabled = true;
            ajaxPost(jsonData, metaResponseHandler).then(response => {
                const activeKeyword = document.getElementById('meta-checkboxes')?.dataset.keywordId;
                if (!response && activeKeyword === publication_keyword_id) {
                    checkbox.checked = previousChecked;
                }
            }).finally(() => {
                checkbox.disabled = false;
            });
        }

        const metaResponseHandler = (response) => {
            const action = response?.action;
            const keyword_id = response?.keyword_id;
            const meta_id = response?.meta_id?.toString();
            if (!action || !keyword_id || !meta_id) return;

            const chip = document.querySelector(`#chip-keyword-${keyword_id} .meta-control`);
            if (!chip) return;

            const dataSelectedMeta = (chip.dataset.selectedMeta ?? '').split(',').filter(Boolean);


            if (action == 'removeMeta') {
                chip.dataset['selectedMeta'] = dataSelectedMeta.filter((i) => i != meta_id).toString();
                const subMeta = document.querySelector(`#chip-keyword-${keyword_id} .sub-meta-${meta_id}`);
                subMeta?.remove();

            } else {
                if (!dataSelectedMeta.includes(meta_id)) dataSelectedMeta.push(meta_id);
                chip.dataset['selectedMeta'] = dataSelectedMeta.toString();
                const metaCB = document.querySelector(`#meta_${meta_id}`);
                const MetaText = metaCB?.nextElementSibling?.textContent?.trim();
                const subMeta = document.querySelector(`#chip-keyword-${keyword_id}`);
                if (!MetaText || !subMeta) return;

                const el = document.createElement("li");
                el.classList.add(`sub-meta-${meta_id}`)
                if (subMeta.querySelector(`.sub-meta-${CSS.escape(meta_id)}`)) return;
                const strong = document.createElement('strong');
                strong.textContent = MetaText;
                el.append(strong);
                subMeta.appendChild(el);
            }

        }


        const saveIndexButton = document.getElementById('saveIndex');

        const initIndexerButton = document.getElementById('initIndexer');


        const synchronizationModal = document.getElementById(
            'modalCloneSynchronization'
        );

        const synchronizationList = document.getElementById(
            'cloneSynchronizationList'
        );

        const applySynchronizationButton = document.getElementById(
            'applyCloneSynchronization'
        );

        let pendingSynchronizationClones = [];

        let pendingSynchronizationRevision = null;

        const showCloneSynchronizationModal = (cloneSync) => {
            if (!synchronizationModal || !synchronizationList) {
                return;
            }

            const revision = cloneSync?.mapping_revision;

            if (
                !isValidMappingRevision(revision) ||
                revision !== publicationState.mappingRevision
            ) {
                alert(
                    'The source mappings have changed. ' +
                    'Reload the editor before synchronizing.'
                );

                return;
            }

            pendingSynchronizationRevision = revision;

            pendingSynchronizationClones =
                cloneSync?.out_of_sync_clones ?? [];

            synchronizationList.replaceChildren();

            if (pendingSynchronizationClones.length === 0) {
                return;
            }

            pendingSynchronizationClones.forEach(clone => {
                const cloneId = Number(
                    clone.cloned_publication_index_id
                );

                const container = document.createElement('div');

                container.className = 'list-group-item';

                const title = document.createElement('strong');

                title.textContent =
                    indexNames[clone.indices_id] ??
                    `Index ${clone.indices_id}`;

                container.append(title);

                [{
                        value: 'sync',
                        label: 'Synchronize with source'
                    },
                    {
                        value: 'detach',
                        label: 'Detach and retain existing mappings'
                    },
                    {
                        value: 'later',
                        label: 'Decide later'
                    }
                ].forEach(option => {
                    const wrapper = document.createElement('div');

                    wrapper.className = 'form-check mt-2';

                    const input = document.createElement('input');

                    input.type = 'radio';
                    input.className = 'form-check-input';

                    input.name = `clone-decision-${cloneId}`;

                    input.id =
                        `clone-decision-${cloneId}-${option.value}`;

                    input.value = option.value;

                    input.checked = option.value === 'sync';

                    const label = document.createElement('label');

                    label.className = 'form-check-label';
                    label.htmlFor = input.id;
                    label.textContent = option.label;

                    wrapper.append(input, label);

                    container.append(wrapper);
                });

                synchronizationList.append(container);
            });

            bootstrap.Modal.getOrCreateInstance(
                synchronizationModal
            ).show();
        };

        const selectAllCloneDecisions = (decision) => {
            synchronizationList?.querySelectorAll(
                'input[type="radio"]'
            ).forEach(input => {
                input.checked = input.value === decision;
            });
        };

        document.getElementById('syncAllClones')
            ?.addEventListener('click', () => {
                selectAllCloneDecisions('sync');
            });

        document.getElementById('detachAllClones')
            ?.addEventListener('click', () => {
                selectAllCloneDecisions('detach');
            });

        const getCloneSynchronizationDecisions = () => {
            return pendingSynchronizationClones.map(clone => {
                const cloneId = Number(
                    clone.cloned_publication_index_id
                );

                const decision = synchronizationList?.querySelector(
                    `input[name="clone-decision-${cloneId}"]:checked`
                )?.value ?? 'later';

                return {
                    cloned_publication_index_id: cloneId,
                    decision
                };
            });
        };

        applySynchronizationButton?.addEventListener(
            'click',
            async () => {

                if (isPublicationBusy()) return;

                const decisions =
                    getCloneSynchronizationDecisions();

                const hasActions = decisions.some(
                    item => item.decision !== 'later'
                );

                if (!hasActions) {
                    bootstrap.Modal.getOrCreateInstance(
                        synchronizationModal
                    ).hide();

                    return;
                }

                const expectedRevision = pendingSynchronizationRevision;

                if (
                    !isValidMappingRevision(expectedRevision) ||
                    expectedRevision !== publicationState.mappingRevision
                ) {
                    alert(
                        'The source revision has changed. ' +
                        'Reload the editor before continuing.'
                    );

                    return;
                }


                const detachCount = decisions.filter(
                    item => item.decision === 'detach'
                ).length;

                if (
                    detachCount > 0 &&
                    !confirm(
                        `Detach ${detachCount} selected clone(s)?\n\n` +
                        'Their existing mappings will be retained, ' +
                        'but future source changes will no longer ' +
                        'affect them.'
                    )
                ) {
                    return;
                }

                publicationState.isSynchronizing = true;

                const controls = Array.from(
                    synchronizationModal.querySelectorAll(
                        'button, input[type="radio"]'
                    )
                );

                const previousDisabledStates = controls.map(
                    control => control.disabled
                );

                controls.forEach(control => {
                    control.disabled = true;
                });

                try {
                    await waitForPendingRequests();

                    if (hasUnsavedChanges()) {
                        throw new Error(
                            'The source contains unsaved changes. ' +
                            'Save the publication before continuing.'
                        );
                    }

                    const response = await publicationRequest({
                        action: 'applyCloneChanges',

                        source_publication_index_id: Number(publicationIndexId),

                        expected_mapping_revision: expectedRevision,

                        decisions
                    });

                    updateCloneSyncState(response);

                    const clones =
                        response.clone_sync?.clones ?? [];

                    renderExistingClones(clones);
                    updateCloneDestinationOptions(clones);

                    const synchronizedCount =
                        response.synchronized?.length ?? 0;

                    const detachedCount =
                        response.detached?.length ?? 0;

                    const postponedCount =
                        response.postponed?.length ?? 0;

                    publicationState.isSynchronizing = false;

                    bootstrap.Modal.getOrCreateInstance(
                        synchronizationModal
                    ).hide();

                    alert(
                        'Clone changes applied successfully.\n\n' +
                        `Synchronized: ${synchronizedCount}\n` +
                        `Detached: ${detachedCount}\n` +
                        `Postponed: ${postponedCount}`
                    );

                } catch (error) {
                    console.error(
                        'Unable to apply clone decisions:',
                        error
                    );

                    alert(error.message);

                } finally {
                    publicationState.isSynchronizing = false;

                    controls.forEach((control, index) => {
                        control.disabled =
                            previousDisabledStates[index];
                    });

                    updateCloneConfirmButton();
                }
            }
        );

        synchronizationModal?.addEventListener(
            'hide.bs.modal',
            event => {
                if (publicationState.isSynchronizing) {
                    event.preventDefault();
                }
            }
        );

        const savePublication = async () => {
            if (publicationState.isSaving) {
                throw new Error(
                    'A publication save is already in progress.'
                );
            }

            publicationState.isSaving = true;

            if (saveIndexButton) {
                saveIndexButton.disabled = true;
            }

            if (initIndexerButton) {
                initIndexerButton.disabled = true;
            }

            try {
                await waitForPendingRequests();

                const snapshot = getPublicationSnapshot();

                const response = await publicationRequest({
                    action: 'update-publication',

                    indices_id: indicesId,
                    publication_id: publicationId,

                    tracks: snapshot.tracks,
                    summary: snapshot.summary,
                    notes: snapshot.notes,
                    keyWords: document.getElementById('keywordBlock')?.value ?? '[]',

                    publicationStatus: snapshot.publicationStatus,

                    optionalFieldsArr: JSON.stringify(
                        snapshot.optionalFieldsArr
                    )
                });

                if (response.publication_index_id) {
                    publicationIndexId = String(
                        response.publication_index_id
                    );
                }

                const savedTracks =
                    typeof response.tracks === 'string' ?
                    response.tracks :
                    snapshot.tracks;

                const trackInput = document.getElementById('track');

                // Do not overwrite changes made while saving.
                if (
                    trackInput &&
                    trackInput.value === snapshot.tracks
                ) {
                    trackInput.value = savedTracks;
                }

                setSavedSnapshot({
                    ...snapshot,
                    tracks: savedTracks
                });

                hasUnsavedChanges();

                updateCloneSyncState(response);

                return response;

            } finally {
                publicationState.isSaving = false;

                if (saveIndexButton) {
                    saveIndexButton.disabled = false;
                }

                if (initIndexerButton) {
                    initIndexerButton.disabled = false;
                }
            }
        };


        const applyMappingPermissions = () => {
            const editable =
                publicationState.mappingEditable &&
                publicationState.cloneStatusLoaded;

            [
                'select-tracks-radio',
                'select-keywords-radio-2',
                'addkeywords'
            ].forEach(id => {
                const element = document.getElementById(id);

                if (element) {
                    element.disabled = !editable;
                }
            });

            document.querySelectorAll(
                '#keywordChips .closebtn'
            ).forEach(button => {
                button.classList.toggle('d-none', !editable);
            });

            const addKeywordButton = document.querySelector(
                'button[onclick="Highlighter.runAddKeyword()"]'
            );

            if (addKeywordButton) {
                addKeywordButton.disabled = !editable;
            }

            if (!editable) {
                const selectOff = document.getElementById(
                    'select-keywords-radio'
                );

                if (selectOff) {
                    selectOff.checked = true;
                }

                removeAllListeners();
                toggleContainerClass();
            }

            updateCloneConfirmButton();
        };

        const renderCloneModalStatus = (response) => {
            const container = document.getElementById('cloneModalStatus');

            if (!container) return;

            const status = response.relationship?.sync_status;

            const states = {
                in_sync: {
                    type: 'success',
                    message: 'This publication is a clone. Status: In sync. ' +
                        'Tracks and keywords are synchronized with the source. ' +
                        'Cloning from this publication is disabled while attached.'
                },
                out_of_sync: {
                    type: 'warning',
                    message: 'This publication is a clone. Status: Out of sync. ' +
                        'The source publication contains mapping changes ' +
                        'that have not been synchronized.'
                },
                detached: {
                    type: 'secondary',
                    message: 'This publication is a detached clone. ' +
                        'Tracks and keywords can be edited independently.'
                }
            };

            const state = response.is_clone ?
                states[status] ?? {
                    type: 'warning',
                    message: 'This publication is a clone with an unknown status.'
                } : {
                    type: 'info',
                    message: 'This publication is not a clone and can be used ' +
                        'as a source for cloning.'
                };

            let sourceMessage = '';

            if (response.is_clone) {
                const sourceIndexId = response.relationship?.source_indices_id;
                const sourcePublicationId =
                    response.relationship?.source_publication_id;

                const sourceLabel = status === 'detached' ?
                    'Originally cloned from' :
                    'Cloned from';

                if (sourceIndexId != null) {
                    const sourceIndexName =
                        indexNames[sourceIndexId] ?? 'Unknown index';

                    sourceMessage =
                        `\n${sourceLabel}: ${sourceIndexId} - ${sourceIndexName}`;

                    if (sourcePublicationId) {
                        sourceMessage += `\nPublication: ${sourcePublicationId}`;
                    }
                } else {
                    sourceMessage =
                        '\nSource publication details are unavailable.';
                }
            }

            container.className = `alert alert-${state.type}`;
            container.style.whiteSpace = 'pre-line';
            container.textContent = state.message + sourceMessage;
        };

        const loadPublicationCloneStatus = async () => {
            if (!publicationIndexId) {
                publicationState.mappingEditable = false;
                publicationState.cloneStatusLoaded = true;

                applyMappingPermissions();

                return;
            }

            const response = await publicationRequest({
                action: 'getCloneStatus',

                publication_index_id: Number(publicationIndexId)
            });

            publicationState.mappingEditable =
                response.mapping_editable === true;

            publicationState.isAttachedClone =
                response.is_attached_clone === true;

            publicationState.cloneStatusLoaded = true;

            updateCloneSyncState(response);


            const serverRevision =
                response.clone_sync?.mapping_revision;

            if (
                !isValidMappingRevision(serverRevision) ||
                serverRevision !== publicationState.mappingRevision
            ) {
                publicationState.mappingEditable = false;
                publicationState.requestFailed = true;

                throw new Error(
                    'The publication was modified while the editor ' +
                    'was loading. Reload the page.'
                );
            }

            applyMappingPermissions();

            renderCloneModalStatus(response);

            const banner = document.getElementById(
                'publicationCloneBanner'
            );

            if (!banner) return;

            if (publicationState.isAttachedClone) {
                banner.textContent =
                    'This publication is attached to a source. ' +
                    `Status: ${getCloneStatusLabel(
                        response.relationship?.sync_status
                    )}. ` +
                    'Tracks and keywords are synchronized from the source. ' +
                    'Metas, notes, summary and answers remain editable.';

                banner.classList.remove('d-none');

            } else if (response.relationship?.sync_status === 'detached') {

                banner.textContent =
                    'This publication is a detached clone. ' +
                    'Its mappings can be edited independently.';

                banner.classList.remove('d-none');

            } else {
                banner.classList.add('d-none');
            }
        };


        const selectSearch = () => {
            let searchInputs = [{
                    inputId: 'publicationIds',
                    searchId: 'publicationIdsDropdown'
                },
                {
                    inputId: 'indexIds',
                    searchId: 'indexIdsDropdown'
                }
            ];

            searchInputs.forEach((item) => {
                const inputSearch = document.getElementById(item.inputId);
                const selectOptions = document.querySelectorAll(`#${item.searchId} li .dropdown-item`);
                if (!(inputSearch instanceof HTMLInputElement)) return;

                inputSearch.addEventListener('keyup', function() {
                    const filter = inputSearch.value.toLowerCase();
                    selectOptions.forEach((option) => {
                        if (option.textContent.toLowerCase().includes(filter)) {
                            option.style.display = '';
                        } else {
                            option.style.display = 'none';
                        }
                    })

                })

            })

        }

        const missingImagesChecker = () => {
            const images = document.querySelectorAll('img');
            const missingImages = [];
            images.forEach((img) => {
                if (!img.complete || img.naturalWidth === 0) {
                    missingImages.push(img.src);
                }
            });
            if (missingImages.length > 0) {
                const alertContainerParent = document.getElementById('missing-images-alert-container');
                const alertContainer = document.getElementById('missing-images-alert');
                if (!alertContainerParent || !alertContainer) return;

                alertContainerParent.classList.remove('d-none');
                missingImages.forEach((imgSrc) => {
                    alertContainer.innerHTML += `<div class="chip chip-warning active" role="chip" aria-label="Missing Image">
                        ${imgSrc}
                    </div>`;
                })

            }
        }

        // Register editor actions after their implementations are initialized.
        cloneModal?.addEventListener('show.bs.modal', event => {
            if (isPublicationBusy()) {
                event.preventDefault();
                return;
            }
            cloneIndicesContainer?.querySelectorAll('input[name="clone_indices[]"]').forEach(checkbox => {
                checkbox.checked = false;
            });
            publicationState.cloneListLoaded = false;
            updateCloneConfirmButton();
            loadExistingClones().catch(error => console.error('Unable to load clones:', error));
        });

        cloneModal?.addEventListener('hide.bs.modal', event => {
            if (publicationState.isCloning || publicationState.isSynchronizing) {
                event.preventDefault();
            }
        });

        cloneIndicesContainer?.addEventListener('change', updateCloneConfirmButton);
        cloneConfirmButton?.addEventListener('click', createClones);
        refreshClonesButton?.addEventListener('click', () => {
            if (isPublicationBusy() || publicationState.cloneListLoading) return;
            loadExistingClones().catch(error => alert(error.message));
        });

        saveIndexButton?.addEventListener('click', async () => {
            if (isPublicationBusy()) return;
            try {
                const response = await savePublication();
                if (response.clone_sync?.requires_clone_sync && !hasUnsavedChanges()) {
                    showCloneSynchronizationModal(response.clone_sync);
                } else {
                    alert(hasUnsavedChanges() ? 'Save complete. New changes remain unsaved.' : 'Save complete.');
                }
            } catch (error) {
                console.error('Unable to save publication:', error);
                alert(error.message);
            }
        });

        initIndexerButton?.addEventListener('click', async () => {
            if (isPublicationBusy()) return;
            try {
                await savePublication();
                if (hasUnsavedChanges()) {
                    alert('Initialization saved, but additional changes remain. Save them before reloading.');
                    return;
                }
                window.location.reload();
            } catch (error) {
                console.error('Unable to initialize editor:', error);
                alert(error.message);
            }
        });

        updateCloneConfirmButton();

        /**
         * trigger functions on page done loading
         */
        document.addEventListener('DOMContentLoaded', async () => {
            selectSearch();

            tracksHighlighter();

            updateDropdownColor();

            showMetaHandler(
                document.getElementById('showMeta')
            );

            missingImagesChecker();

            setSavedSnapshot();

            if (saveIndexButton) {
                applyMappingPermissions();

                try {
                    await loadPublicationCloneStatus();

                } catch (error) {
                    console.error(
                        'Unable to retrieve clone status:',
                        error
                    );

                    publicationState.mappingEditable = false;
                    publicationState.cloneStatusLoaded = false;

                    applyMappingPermissions();

                    alert(
                        'Unable to verify publication clone status. ' +
                        'Track and keyword editing has been disabled.'
                    );
                }
            }
        });


        window.addEventListener('beforeunload', event => {
            if (
                hasUnsavedChanges() ||
                Boolean(document.getElementById('addkeywords')?.value.trim()) ||
                publicationState.pendingRequests.size > 0 ||
                isPublicationBusy()
            ) {
                event.preventDefault();

                event.returnValue = '';
            }
        });
        // const init = () => {

        // }
        // init();
    </script>

    <?php include __DIR__ . '/../includes/script.import.inc.php'; ?>
    <?php include __DIR__ . '/../../includes/script.nav.inc.php'; ?>
    <?php include __DIR__ . '../../includes/footer.inc.php'; ?>
</body>

</html>