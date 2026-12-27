# Fase WP 1 — test del plugin

## Come si eseguono

```
docker compose exec -T web sh -c 'cd /var/www/html/wordpress/wp-content/plugins/lavolta-core && php tests/prepare-db.php && /var/www/html/vendor/bin/phpunit'
```

Database `agriturismo_wp_test`, prefisso `wpt_`, PHP con fuso UTC (come WordPress). PHPUnit e PHPMailer vengono dal `vendor/` della radice; host e credenziali dal `.env` della radice.

## Risultati (2026-12-26)

| Esecuzione | Test | Errori | Fallimenti |
|---|---|---|---|
| Ordine normale | 1246 (16269 asserzioni) | 0 | 2 |
| `--order-by=random` (seed 1798283007) | 1246 (16267 asserzioni) | 0 | 2 |

I 2 fallimenti sono `MediaServiceTest::testAnUnwritable{Public,Master}FolderLeavesNothingBehind`: i test girano come root, che ignora `chmod 0555`. Eseguiti come `www-data` passano. Sono gli stessi 2 della baseline della radice.

| Suite | Radice | Plugin |
|---|---|---|
| Unit | 645 | 520 |
| Integration | 756 | 698 |
| Concurrency | 28 | 28 |
| Http | 403 | 0 |
| Totale | 1832 | 1246 |

(Conteggi di `phpunit --list-tests`, con i casi dei data provider.) 1208 casi hanno lo stesso nome nelle due suite, 38 sono solo del plugin (nuovi o rinominati, per esempio `SeededContentTest`). Sotto, l'elenco per metodo di ciò che manca.

## Test esclusi (487 metodi)

Regola: esclusi solo i test che dipendono dallo strato HTTP o dalle migrazioni storiche 0001–0014. Alcuni non rientrano in nessuna delle due categorie perché provano **codice che non è nel plugin** (`bin/*.php`, `ProductionCheck`, `InvisibleChars`, fogli di stile): sono indicati con il motivo e **vanno approvati**.

### `tests/Http/AccountTest.php` (23 di 23)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 2).

- `testTheAccountPageIsForTheLoggedInAdminOnly`
- `testPostsWithoutATokenOrFromAnotherSiteAreRefusedAndChangeNothing`
- `testThePageShowsTheUserTheLastAccessAndTheFailedAttempts`
- `testTheVeryFirstAccessSaysThereIsNoPreviousOne`
- `testTheMenuHasTheAccountEntry`
- `testAWrongCurrentPasswordChangesNothingAndIsCounted`
- `testAnUnacceptableNewPasswordChangesNothingAndSaysWhy`
- `testChangingThePasswordWorksAndClosesTheOtherSessionsButNotThisOne`
- `testTheSuccessMessageIsShownOnTheNextPage`
- `testThePasswordIsNeverWrittenAnywhere`
- `testThePasswordCannotBeGuessedWithUnlimitedTries`
- `testClosingAllDevicesEndsTheOtherSessionsKeepsThisOneAndKeepsThePassword`
- `testClosingAllDevicesNeedsTheCurrentPassword`
- `testASessionOpenedAfterClosingWorksNormally`
- `testTheConfirmationPageAsksForThePasswordAndRemembersWhereToGo`
- `testAHostileReturnAddressIsReplacedByTheAdminHome`
- `testAWrongPasswordConfirmsNothingAndIsCounted`
- `testARightPasswordConfirmsAndTheConfirmationIsRemembered`
- `testTheConfirmationLastsFiveMinutes`
- `testAConfirmationIsNotValidInAnotherSession`
- `testChangingThePasswordClearsTheConfirmation`
- `testClosingAllDevicesClearsTheConfirmation`
- `testTheConfirmationHasItsOwnLimitOfAttempts`

### `tests/Http/AdminAccessTest.php` (17 di 17)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 2).

- `testEveryAdminRouteIsInTheReviewedMatrix`
- `testRouteEnumerationIsNotVacuous`
- `testAnonymousGetIsRedirectedToTheLoginPageWithoutAnyContent`
- `testAnonymousPostGets401AndChangesNothing`
- `testAnonymousPostWithAValidCsrfTokenOfAnonymousSessionIsStill401`
- `testUnknownAdminUrlsRevealNothingToAnonymousVisitors`
- `testUrlsThatMerelyStartWithAdminAreNotPartOfTheAdminArea`
- `testEveryAdminResponseIsPrivate`
- `testAnonymousTrafficCreatesNoSessionAndNoCookie`
- `testThePublicSiteDoesNotLinkToTheAdminArea`
- `testLoginPageIsReachableAndHasAFormWithAToken`
- `testThereIsNoPublicWayToCreateAnAdmin`
- `testLoginRejectsWrongCredentialsWithAGenericMessage`
- `testLoginWithoutCsrfTokenIsRefused`
- `testLoginIsRateLimitedAfterFiveFailures`
- `testSuccessfulLoginGrantsAccess`
- `testOversizedRequestsAreRefusedBeforeAnythingElse`

### `tests/Http/AdminActionsTest.php` (37 di 37)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 2).

- `testRequestListFiltersByStatusApartmentAndPeriod`
- `testBookingListFiltersByOriginStatusAndPeriod`
- `testListsArePaginated`
- `testInvalidFiltersAreRejectedWithoutTouchingTheDatabaseLayer`
- `testRouteParametersMustBePositiveIntegers`
- `testRequestDetailShowsTheServerCalculatedPrice`
- `testConfirmingARequestCreatesTheBookingAndIsVisibleEverywhere`
- `testConfirmationOfATakenPeriodShowsWhatBlocksItAndChangesNothing`
- `testRepeatingAConfirmationDoesNotDuplicateTheBooking`
- `testRejectingARequest`
- `testManualBookingFormDoesNotOfferTheWebsiteOrigin`
- `testManualBookingEndToEnd`
- `testManualBookingOnTakenDatesKeepsWhatWasTypedAndExplainsTheConflict`
- `testManualBookingValidationErrorsAreShownNextToTheFields`
- `testManualBookingRespectsCapacityWhenConfigured`
- `testBlockLifecycleAndCalendar`
- `testBlockOverAConfirmedBookingIsRefusedWithTheConflictShown`
- `testBlockValidationMapsDateErrorsToTheFormFields`
- `testCancellationNeedsAConfirmationPageAndReopensTheDates`
- `testCancellingABookingFromARequestAlsoMarksTheRequest`
- `testEditingAnApartment`
- `testApartmentLimitsAreAppliedByThePublicRequest`
- `testDeactivatingAnApartmentStopsNewRequests`
- `testInvalidApartmentDataIsRefusedAndTheFormKeepsTheValues`
- `testPriceListEditingChangesRealPricesWithoutTouchingCode`
- `testPriceListPageShowsDatesWithoutARateAndRulesOfTheApartment`
- `testPriceListValidationAndMissingItems`
- `testAuditLogListsWhatHappened`
- `testDashboardCounts`
- `testCalendarShowsBookingsOnTheRightNightsAndValidatesTheMonth`
- `testGuestSuppliedTextIsEscapedOnEveryPage`
- `testNotFoundAndMethodErrorsInsideAdminAreFriendlyAndLeakNothing`
- `testADirectRejectionPostWithoutTheConfirmationStepChangesNothing`
- `testTheConfirmationPageShowsTheSummaryAndTheExactEmailAndWritesNothing`
- `testTheConfirmationPageOfADecidedOrUnknownRequestIsRefused`
- `testTheRejectButtonIsSeparatedFromTheConfirmButton`
- `testAdminPagesHaveTheNavigationAndNoScripts`

### `tests/Http/AdminCsrfTest.php` (11 di 11)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 2).

- `testEveryPostWithoutAValidTokenIsForbiddenAndChangesNothing`
- `testTheTokenInTheQueryStringIsIgnored`
- `testRequestsFromAnotherSiteAreForbiddenEvenWithAValidToken`
- `testTheSameSiteOriginOrNoBrowserHintReachesTheHandler`
- `testAValidTokenReachesTheHandlerOfEveryPostRoute`
- `testGetRequestsNeverChangeTheDatabase`
- `testActionUrlsCannotBeTriggeredWithGet`
- `testMethodOverrideTricksDoNotWork`
- `testLoginIsAlsoCsrfProtectedAndTheTokenRotatesAtLogin`
- `testRefusedRequestsAreLoggedWithoutSecrets`
- `testTokenCannotBeReusedByAnotherClientSession`

### `tests/Http/AdminExportTest.php` (8 di 8)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 2).

- `testRequestsCsvFormatAndHeaders`
- `testBookingsCsvFormat`
- `testNoCellCanBeInterpretedAsAFormula`
- `testFiltersApplyToTheExport`
- `testExportRequiresLoginAndRefusesBadFilters`
- `testAnonymousRequestForTheCsvLeaksNothing`
- `testExportPageOffersBothDownloads`
- `testExportIsCsvInjectionSafeEvenForTheHeaderOfEmptyData`

### `tests/Http/AdminMailTest.php` (21 di 21)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 2).

- `testConfirmingSendsTheGuestMessageAndSaysSo`
- `testAnSmtpOutageDoesNotStopTheConfirmationAndIsShownToTheAdmin`
- `testTheAdminCanRetryOnceTheServerIsBack`
- `testAnEarlierQueuedMessageIsDeliveredTogetherWithTheNextDecision`
- `testRejectingInEnglishSendsAnEnglishMessage`
- `testARejectionWithAnSmtpOutageIsStillARejection`
- `testTheEmailPageListsFiltersAndValidates`
- `testNoAcknowledgementIsEverSentToTheGuestOnSubmission`
- `testCancellingNeverSendsAnythingByItself`
- `testTheDraftIsEditableAndNotSentUntilTheAdminSendsTheEditedText`
- `testAFailedCancellationEmailKeepsTheTextForARetry`
- `testTheDraftIsOnlyForCancelledBookingsAndValidatesTheText`
- `testABookingWithoutAnEmailAddressCannotBeSentTheDraft`
- `testTheDraftEscapesGuestSuppliedText`
- `testTheDraftCanBeCreatedInEnglish`
- `testTheRequestPageHasAValidWhatsAppLinkWithAnEditableMessage`
- `testNationalAndInternationalNumbersBothWork`
- `testNoLinkIsOfferedForAnUnusableNumber`
- `testTheBookingPageHasAWhatsAppLinkForManualBookingsToo`
- `testTheQueueScriptSendsWhatIsDue`
- `testTheMailPagesAreProtectedLikeEveryOtherAdminPage`

### `tests/Http/AdminSessionTest.php` (12 di 12)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 2).

- `testLogoutEndsTheSessionEvenIfTheOldCookieIsReplayed`
- `testSessionFixationIsDefeated`
- `testUnknownSessionIdsAreNotAdopted`
- `testSessionsExpireAfterBeingIdle`
- `testSessionsExpireAfterTheAbsoluteLifetime`
- `testActivityKeepsTheSessionAlive`
- `testChangingThePasswordEndsEverySession`
- `testDeletingTheAccountEndsTheSession`
- `testASessionOfADifferentAdminRowDoesNotSurviveAnIdSwap`
- `testSessionCookieFlags`
- `testSessionCookieIsSecureWhenTheSiteRunsOverHttps`
- `testTheSessionCookieIsNotReadableAsAPlainValueInPages`

### `tests/Http/AdminStyleHttpTest.php` (6 di 6)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 2).

- `testEverySignedInAdminPageUsesTheAdminStylesheetOnly`
- `testTheCurrentMenuEntryFollowsThePage`
- `testTheLoginPageIsASingleCardWithoutTheMenu`
- `testErrorPagesOfTheAdminUseTheSameStyle`
- `testThePublicSiteIsUntouched`
- `testBothStylesheetsAreServedAndDoNotLoadAnythingElse`

### `tests/Http/AlternativeDatesHttpTest.php` (5 di 5)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 5).

- `testWhenNothingIsFreeTheNearbyDatesAreOfferedAndWork`
- `testNoBlockOfAlternativesWhenTheDatesAreFree`
- `testTheEnglishPageOffersThemInEnglish`
- `testAGroupNoApartmentHoldsGetsAMessageToContactUs`
- `testNoGroupMessageWhenAnApartmentHasNoCapacityConfigured`

### `tests/Http/ApartmentContentHttpTest.php` (32 di 32)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 3 e 4).

- `testNewAdminActionsNeedLoginAndAToken`
- `testThePhotosOfAnApartmentAreManagedFromItsPage`
- `testChangingTheIdsInAFormCannotReachAnotherApartmentsGallery`
- `testBadIdsInGalleryActionsAreNotFound`
- `testAPhotoInUseCannotBeDeletedFromTheLibraryPage`
- `testTheFormShowsTheNewFieldsWithTheirHints`
- `testTheFormSavesDetailsAndAmenities`
- `testErrorsAreShownNextToTheFieldsAndEverythingTypedIsKept`
- `testTwoTabsOnTheApartmentFormAreHandled`
- `testDeactivatingAnApartmentWithFutureDemandAsksForConfirmation`
- `testTheApartmentListShowsHowManyPhotosEach`
- `testTheCataloguePageListsTheSeededInactiveServices`
- `testAServiceIsAddedEditedMovedAndDeleted`
- `testBadServicesShowErrorsAndKeepWhatWasTyped`
- `testAServiceInUseCannotBeDeletedAndTheRefusalNamesTheApartments`
- `testTwoTabsOnAServiceAreHandledAndUnknownIdsAreNotFound`
- `testHtmlInServiceNamesIsShownAsText`
- `testWithoutPhotosThePagesAreAsBefore`
- `testTheGalleryHasACoverLazyPicturesAndTheirDescriptions`
- `testTheVariantsOfAGalleryPhotoAreServed`
- `testAMissingFileGivesThePlaceholderNotAnError`
- `testTheCoverIsOnTheCardsAndInTheSocialPreview`
- `testAnInactiveApartmentStaysNotFoundWhateverItHas`
- `testShortDescriptionsAppearOnTheCardsOnlyInTheLanguageThatHasThem`
- `testAmenitiesFromTheCatalogueAreShownAndTheInactiveOnesAreNot`
- `testAnApartmentWithoutAmenitiesHasNoServicesSectionAndTheOldTextStillWorks`
- `testFloorAndAccessibilityAreShownOnlyWhenStated`
- `testTheComparisonTableIsBuiltFromTheData`
- `testTheComparisonTableNeedsAtLeastTwoApartments`
- `testTextsOfTheAdminAreEscapedOnThePublicPages`
- `testTheDescriptionForSearchEnginesFallsBackToTheShortOneAndThenTheStartOfTheText`
- `testPublicPagesAreStillFastToBuildWithManyPhotos`

### `tests/Http/BookingToolsHttpTest.php` (19 di 19)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 2 e 3).

- `testTheSimulatorShowsEveryApartmentWithItsPriceLineByLine`
- `testTheSimulatorExplainsAndKeepsTypedValuesOnErrors`
- `testTheSimulatorEscapesWhatIsTyped`
- `testModifyingABookingEndToEnd`
- `testTheModificationExplainsADateConflictAndKeepsWhatWasTyped`
- `testTwoTabsOnABookingTheSecondIsToldAndNothingIsLost`
- `testBelowTheMinimumTheModificationAsksToConfirm`
- `testACancelledBookingHasNoModifyPageAndAnUnknownOneIs404`
- `testRestoringFromThePageOfACancelledBooking`
- `testRestoringOverTakenDatesIsRefusedWithTheReason`
- `testASeasonalClosureFromTheBlocksPage`
- `testAClosureWithABookingInTheWayCreatesNothingAndNamesTheApartment`
- `testCopyingPeriodsFromTheListinoPage`
- `testCopyingToNextYear`
- `testCopyWithoutAChoiceExplainsAndChangesNothing`
- `testAPeriodOfAnotherApartmentCannotBeSmuggledIntoACopy`
- `testTheTotalCanBeSuggestedByTheListAndNothingIsSaved`
- `testNoSuggestionWhenTheListDoesNotCoverTheNights`
- `testSuggestionWithBadDatesShowsTheErrorBesideTheField`

### `tests/Http/ContentImportHttpTest.php` (8 di 8)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 4 e 6).

- `testAfterTheImportEveryPageInBothLanguagesIsTheSameAsBefore`
- `testTheLegalPagesStillShowTheDraftNoticeAndTheirText`
- `testNoProposalAppearsAnywhereOnThePublicSite`
- `testTheOldAddressGoesToTheNewPageInOneStep`
- `testOnlyTheOldAddressIsRedirected`
- `testPagineListsTheProposalsAndTurnsRedAfterThirtyDays`
- `testThePagineListHasNoReminderWhenThereIsNoProposal`
- `testShowingAProposalFromTheAdminIsRefusedWithAClearMessage`

### `tests/Http/EndToEndTest.php` (3 di 3)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 2 e 5).

- `testTheWholeJourneyFromVisitorToCancellation`
- `testTwoVisitorsAskForTheSameDatesAndOnlyOneRequestCanBeConfirmed`
- `testAVisitorCannotConfirmRejectOrCancelEvenWithAValidPublicToken`

### `tests/Http/ExistingFixesTest.php` (15 di 15)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 2 e 5).

- `testAnotherHostNameIsSentToTheConfiguredAddressKeepingPathAndQuery`
- `testTheTargetNeverFollowsAHostileHostHeaderOrAddress`
- `testTheConfiguredHostIsServedAndFormsAreNotRedirected`
- `testBehindAProxyThatSendsTheOriginalHostNothingIsRedirected`
- `testWithoutAppUrlThereIsNoRedirectAtAll`
- `testTheReceivedPageShowsOnlyARealRecentReference`
- `testTheSameFormSentTwiceIsOneRequestWithTheSameReferenceAndOneEmail`
- `testAFreshFormWithTheSameDataIsAGenuinelyNewRequest`
- `testChangingTheDataOfTheSameFormIsANewRequestNotAReplay`
- `testAnInvalidSecondSendDoesNotReplaceTheStoredRequest`
- `testForgedForwardingHeadersDoNotHelpToGetAroundThePublicLimit`
- `testForgedForwardingHeadersDoNotHelpToGetAroundTheLoginLimit`
- `testInvisibleAndDirectionCharactersInANameDoNotReachTheDatabase`
- `testTheDashboardCountsTheFailedLoginsOfTheLast24Hours`
- `testTheDashboardWarnsAfterManyFailedLogins`

### `tests/Http/MediaAdminTest.php` (21 di 21)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 6).

- `testAnonymousVisitorsCannotSeeOrUploadPhotos`
- `testAnUploadWithoutTheCsrfTokenIsRefused`
- `testEveryPhotoActionNeedsLoginAndAToken`
- `testTheMenuLinksToThePhotoLibrary`
- `testThePageShowsTheLimitsOfThisServerAndTheSpaceUsed`
- `testAPhotoIsUploadedListedAndServed`
- `testADuplicateIsAllowedButFlagged`
- `testUnusableFilesShowAMessageAndKeepWhatWasTyped`
- `testWithoutAFileOrWithBadDescriptionsTheErrorsAreNextToTheFields`
- `testADescriptionWithHtmlIsShownAsText`
- `testAFileBetweenTheCeilingAndTheRouteLimitIsRefusedWithAMessage`
- `testARequestOverTheUploadRouteLimitIsRefusedWith413`
- `testEveryOtherRouteStillRefusesMoreThanOneMegabyte`
- `testTooManyUploadsInAnHourAreRefused`
- `testADescriptionCanBeEditedAndTwoTabsAreHandled`
- `testUnknownPhotosAreNotFound`
- `testVariantsCanBeRebuiltFromThePage`
- `testDeletingGoesThroughAConfirmationPage`
- `testEveryChangeIsInTheHistory`
- `testThePhotoFolderHtaccessIsCompatibleWithPhpFpm`
- `testApacheDoesNotRunAScriptPlacedInThePhotoFolder`

### `tests/Http/MinimumGuestsHttpTest.php` (10 di 10)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 3 e 5).

- `testOnePersonSeesTheReasonAndNoButton`
- `testTwoPeopleSeeTheButtonAndTheEnglishPageSaysTheSame`
- `testWithTheRuleOffOneAdultIsOffered`
- `testTheAddressOfStep3WithOnePersonSendsBackToTheList`
- `testAForgedSubmitWithOnePersonStoresNothing`
- `testTodayIsRefusedWithTheDefaultNoticeAndTomorrowIsAccepted`
- `testTheNoticeFollowsTheSettings`
- `testAManualBookingBelowTheMinimumShowsAWarningThenSavesWhenConfirmed`
- `testApartmentFormShowsTheRuleSavesItAndKeepsTheNumberWhenSwitchedOff`
- `testTheFormExplainsAWrongMinimumNextToTheField`

### `tests/Http/PageContentHttpTest.php` (29 di 29)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 4 e 6).

- `testEveryPagesActionNeedsLoginAndAToken`
- `testWithTheTablesEmptyThePagesAreTheOnesTheSiteAlwaysHad`
- `testWithTheTablesEmptyTheHomeAndTheListAreUnchanged`
- `testThePagesAreListedAndTheirFormsOpen`
- `testUnknownPagesAndBadIdsAreNotFound`
- `testSavingAPageShowsItsTextsOnTheSiteInBothLanguages`
- `testWithoutAnEnglishTextThePageKeepsTheEnglishTextOfBeforeAndNeverShowsItalian`
- `testTheIntroductionAndTheTitleOfTheContactAndApartmentsPagesAreEditable`
- `testPageErrorsAreShownNextToTheFieldWithEverythingKept`
- `testTwoTabsOnTheSamePageTheSecondIsWarned`
- `testMarkupInEveryFieldIsShownAsTextEverywhere`
- `testASectionIsAddedEditedMovedHiddenAndDeletedFromTheAdmin`
- `testSectionErrorsAreShownNextToTheFieldWithEverythingKept`
- `testThirtyOneSectionsAreNotAccepted`
- `testTwoTabsOnTheSameSectionTheSecondIsWarned`
- `testChangingTheIdsInAnAddressCannotReachASectionOfAnotherPage`
- `testASectionCannotBeShownWithoutATitleAndSomething`
- `testVisibleSectionsAppearInOrderAndHiddenOnesNowhere`
- `testAHiddenSectionIsNotInTheMetaDescriptionTheOpenGraphOrTheStructuredData`
- `testEnglishLeavesOutIncompleteSectionsAndSaysTheTextIsBeingPrepared`
- `testPagesWithoutSectionsKeepTheirPlaceholder`
- `testAVeryLongTextAndAnExternalLinkKeepTheLayoutIntact`
- `testEverySectionLinkIsHttpsAndOpensSafely`
- `testPhotosOfSectionsAndTheHome`
- `testAHomeWithoutAPhotoOrWithMissingFilesKeepsThePlaceholderAndNoSocialImage`
- `testThePhotosInUseCannotBeDeletedFromThePhotoPage`
- `testTheDraftNoticeFollowsTheFlag`
- `testALegalPageWithSectionsShowsThemInsteadOfTheTextOfBefore`
- `testTheSitemapHreflangAndCanonicalsDoNotChangeWhenPagesAreWritten`

### `tests/Http/PublicAdditionsTest.php` (5 di 5)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 4; in fase WP 4 si è visto che i metodi ai righi 290 e 318 riguardano in parte il modulo pubblico, fase 5: vedi `docs/WORDPRESS_FASE4_TEST.md`).

- `testTheAdminEditsAmenitiesAndThePublicPageListsThemInEachLanguage`
- `testNoAmenitiesSectionWithoutAmenities`
- `testAdminRejectsInvalidAmenitiesAndKeepsWhatWasTyped`
- `testApartmentStructuredDataHoldsOnlyWhatTheAdminEntered`
- `testMapsLinkAndWhatsAppWithTheStayAppearOnlyWhenConfigured`

### `tests/Http/PublicAntispamTest.php` (9 di 9)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 5).

- `testSubmittingTheCustomerFormTooFastIsRefusedAndTheDelayThenPasses`
- `testTheSummaryAndSendStepsRejectMissingTamperedForeignAndOtherPurposeTokens`
- `testAValidTokenIsAccepted`
- `testAnExpiredTokenAsksToSendTheFormAgain`
- `testPostsFromAnotherSiteAreRefusedEvenWithAValidToken`
- `testTheHoneypotDropsTheRequestSilently`
- `testTheHoneypotFieldIsHiddenFromPeopleAndAssistiveTechnology`
- `testTooManySendsFromOneClientAreRefusedWithoutStoringAnyIpAddress`
- `testTheRateLimitDoesNotAffectBrowsingOrTheAdminLogin`

### `tests/Http/PublicPagesTest.php` (19 di 19)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 4).

- `testEveryInformationalPageAnswers200WithItsLanguage`
- `testEveryApartmentHasItsOwnPageInBothLanguages`
- `testTitlesAreUniqueAndEachPageHasCanonicalAndHreflang`
- `testTheLanguageSwitchLeadsToTheEquivalentPage`
- `testPublicPagesNeverSetACookieAndNeverLinkToTheAdminArea`
- `testPagesCarryNoScriptAndNoExternalResources`
- `testPhotographsAreMarkedPlaceholders`
- `testUnknownUrlsGetAProper404InTheRightLanguage`
- `testInactiveApartmentsAreNotPublic`
- `testTrailingSlashRedirectsToTheCanonicalUrl`
- `testPagesRefuseWritingMethodsAndAcceptHead`
- `testApartmentPageShowsOnlyWhatTheAdminFilledIn`
- `testAdminTextIsEscapedOnPublicPages`
- `testContactDetailsAreOmittedUntilConfiguredAndNoWhatsAppButtonWithoutNumber`
- `testConfiguredContactDetailsAppearWithSafeLinks`
- `testRequestFlowPagesAreNoindexAndNotCacheable`
- `testSecurityHeadersAreSentOnPublicPages`
- `testNoPublicPageWritesToTheDatabase`
- `testRoutesTableMatchesWhatTheRouterServes`

### `tests/Http/PublicRequestFlowTest.php` (22 di 22)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 5).

- `testFullFlowStoresAPendingRequestWithTheServerSidePrice`
- `testEnglishFlowStoresTheEnglishLocale`
- `testNothingSentByTheBrowserCanChangeThePriceOrTheStatus`
- `testTheLanguageOfTheRouteWinsOverAFieldSentByTheBrowser`
- `testWithoutAPriceListTheRequestIsStillSavedAsPriceToBeConfirmed`
- `testTheAdminSeesTheNewRequestAsPending`
- `testApartmentsAlreadyBookedAreNotOffered`
- `testBlockedDatesAndPartialOverlapsAreNotOffered`
- `testBackToBackStaysRemainAvailable`
- `testTooManyGuestsLeavesNoApartmentAndSaysSo`
- `testPetsNotAllowedAndMinimumStayAreExplainedAndCannotBeChosen`
- `testAnApartmentThatTakesNoOnlineRequestsCannotBeChosen`
- `testDatesTakenBetweenSummaryAndSendAreRefusedWithoutStoringAnything`
- `testStepOneRejectsInvalidDatesAndGuestsKeepingWhatWasTyped`
- `testStepOneSurvivesArraysAndEmptyInput`
- `testCustomerDataErrorsShowMessagesAndKeepTheOtherFields`
- `testPrivacyConsentIsRequiredAndNothingIsStoredWithoutIt`
- `testEnglishErrorMessagesAreInEnglish`
- `testCustomerTextIsStoredExactlyAndShownEscaped`
- `testEditingTheDataFromTheSummaryShowsTheFormFilledInAgain`
- `testUnknownOrMaliciousApartmentSlugsCannotBeSent`
- `testReceivedPageShowsOnlyAWellFormedReference`

### `tests/Http/PublicSeoTest.php` (17 di 17)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 4).

- `testRobotsTxtBlocksTheAdminAndTheFlowStepsAndPointsToTheSitemap`
- `testSitemapListsEveryPublicPageOnceWithLanguageAlternates`
- `testSitemapLeavesOutFlowStepsAdminAndInactiveApartments`
- `testRobotsAndSitemapAreNotLinkedOrServedByTheAdminGuards`
- `testEveryIndexablePageHasSocialMetadataInItsLanguage`
- `testFaviconAndStylesheetAreServedWithAVersionForLongCaching`
- `testBreadcrumbsAppearOnInnerPagesNotOnTheHomeOrTheFlow`
- `testBreadcrumbStructuredDataMirrorsTheVisibleBreadcrumb`
- `testNoBusinessStructuredDataWithoutRealContactDetails`
- `testBusinessStructuredDataUsesOnlyConfiguredDetailsAndIsInjectionSafe`
- `testEachPageHasOneH1AndHeadingsNeverSkipALevel`
- `testLandmarksAreUniqueAndLabelled`
- `testEveryFormControlHasALabelAndErrorsPointToExistingElements`
- `testNoDuplicateIdsOnAnyPage`
- `testLinksHaveAccessibleNamesAndExternalOnesAreSafe`
- `testTheCssMeetsTheTouchTargetAndMotionRules`
- `testPublicPagesAreLightweight`

### `tests/Http/RulesAndPricesHttpTest.php` (13 di 13)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 3 e 5).

- `testTheManagerSeesWhenTheListChangedAndConfirmationKeepsTheQuotedPrice`
- `testNoNoticeOnADecidedRequest`
- `testARequestWhoseArrivalHasPassedIsExpiredAndCannotBeConfirmed`
- `testAFutureRequestIsNotExpired`
- `testASecondConfirmOrCancelGivesAClearMessageNotAnError`
- `testARateOfZeroOrAHugeOneAsksForConfirmation`
- `testTwoTabsOnARateAreNotOverwrittenAndTheTypedValuesStay`
- `testTwoRulesThatAddUpAreSavedWithANoticeAndListed`
- `testRuleFormCarriesTheVersionAndRefusesAStaleOne`
- `testTheIndicativePriceNoteAppearsAfterSavingTheApartment`
- `testTheSettingsPageHasTheNewFieldsAndSavesThem`
- `testTheSummaryShowsTheConditionsAndTheTaxNoteAsPlainText`
- `testNothingIsShownWhenNothingIsWrittenAndNeverTheOtherLanguage`

### `tests/Http/SecurityTest.php` (7 di 7)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 2 e 4).

- `testSecurityHeadersAreOnEveryKindOfResponseAndPhpIsNotAdvertised`
- `testStrictTransportSecurityOnlyWhenTheSiteIsConfiguredForHttps`
- `testServerErrorsShowNothingEvenWithDebugSwitchedOnInProduction`
- `testHostileInputInEveryPublicParameterIsHarmless`
- `testHostileInputInTheFormFieldsIsStoredAsTextAndNeverExecuted`
- `testRequestBodiesAboveTheLimitAreRefused`
- `testNoPersonalDataOrSecretReachesTheLogs`

### `tests/Http/SiteSettingsTest.php` (24 di 24)

Motivo: strato HTTP del vecchio sito (router, richiesta, sessione, CSRF, controller, template): non portato; va riscritto con test a scatola nera contro WordPress (fase 3).

- `testAnonymousVisitorsCannotSeeOrChangeTheSettings`
- `testAPostWithoutTheCsrfTokenIsRefused`
- `testTheMenuLinksToTheSettings`
- `testTheFormShowsEveryFieldWithItsLimitAndWhatHappensWhenItIsEmpty`
- `testTheFormShowsTheStoredValuesEscaped`
- `testSavingShowsTheDetailsEverywhereOnThePublicSite`
- `testStructuredDataOnTheHomePageUsesTheSettingsAndOnlyFilledInFields`
- `testEmptyFieldsDisappearFromThePublicSiteWithoutPlaceholders`
- `testAnEmptyFreshInstallationShowsNoContactDetailsAtAll`
- `testTextTypedByTheOwnerIsAlwaysEscaped`
- `testAnInvalidFormIsNotSavedAndKeepsEverythingTyped`
- `testAnActiveNoticeNeedsItsItalianText`
- `testASecondTabWithAnOldFormIsRefusedWithoutLosingWhatWasTyped`
- `testAFormWithoutOrWithAForgedVersionIsRefused`
- `testEverySaveIsInTheHistory`
- `testTheNoticeAppearsOnEveryPageInTheRightLanguage`
- `testTheNoticeDoesNotAppearOnEnglishPagesWithoutAnEnglishText`
- `testTheNoticeDisappearsByItselfAfterItsLastDayEvenWithTheCache`
- `testTheNoticeTextIsShownAsTextAndTurnedOffWithTheSwitch`
- `testApartmentsUseTheSharedTimesAndRulesUnlessTheyHaveTheirOwn`
- `testWithoutSharedValuesApartmentsShowNoTimesOrRules`
- `testTheEnvironmentIsUsedOnlyForWhatTheSettingsLeaveEmpty`
- `testWhenTheDatabaseIsDownPagesUseTheCacheOrAShortUnavailablePage`
- `testWhenTheDatabaseIsDownAndThereIsNoCacheThePagesStillAnswerWithoutAnError`

### `tests/Integration/AuditPrivacyTest.php` (1 di 8)

- `testTheCommandSimulatesByDefault`: riga di comando `bin/privacy.php`, non portata.

### `tests/Integration/ConsistencyCheckerTest.php` (1 di 12)

- `testTheCommandReportsAndSetsTheExitCode`: riga di comando `bin/check-consistency.php`; la sostituisce `wp lavolta doctor`, provato a mano in WordPress.

### `tests/Integration/ContentImportTest.php` (6 di 19)

Motivo: migrazione storica 0013: provano l'importatore (ripetizione, testi del titolare mai sovrascritti, fine riga del file SQL). Le regole su bozze, proposte e testi del seed sono in `tests/Integration/SeededContentTest.php`.

- `testTheLineEndingsOfTheCheckoutCannotChangeAnImportedText`
- `testRunningTheImportAgainChangesNothing`
- `testTheOwnersTextsAreNeverOverwritten`
- `testAPageThatAlreadyHasSectionsGetsNone`
- `testASectionTheOwnerDeletedIsNotBroughtBackByAnotherPageImport`
- `testTheMigrationIsTheLastOneThatWritesContent`

### `tests/Integration/CreateAdminCommandTest.php` (9 di 9)

Motivo: `bin/create-admin.php` e tabella `admin` non esistono più (l'account è un utente WordPress).

- `testPrintSqlNeverTouchesTheDatabase`
- `testThePasswordIsReadFromTheTerminalAndNeverFromTheArguments`
- `testOnlySqlGoesToTheOutputAndTheQuestionsGoToTheErrorStream`
- `testTheHashInTheSqlVerifiesTheChosenPassword`
- `testTheSqlCreatesTheAccountOnAnEmptyTable`
- `testTheSameSqlRecoversAForgottenPasswordAndKeepsASingleAccount`
- `testTheSameRulesAsTheAccountPageApply`
- `testDifferentConfirmationAndUnknownOptionsAreRefused`
- `testAnInvalidUserNameIsRefused`

### `tests/Integration/DataConstraintsMigrationTest.php` (2 di 2)

Motivo: migrazione storica 0007 (controllo dei dati esistenti prima di aggiungere i vincoli); i vincoli sono nello schema consolidato e in `DataConstraintsTest`.

- `testExistingRowsThatBreakARuleStopTheMigrationBeforeAnythingChanges`
- `testACleanDatabaseMigratesStraightThrough`

### `tests/Integration/MinimumGuestsTest.php` (1 di 21)

- `testTheMigrationSwitchesTheRuleOnWithTwoOnEveryApartment`: legge il file della migrazione storica 0014; la stessa regola sul seed è in `MigratorDatabaseTest::testTheRealMigrationsCreate…`.

### `tests/Integration/OptimizeImagesCommandTest.php` (4 di 4)

Motivo: `bin/optimize-images.php` scrive le immagini del tema del vecchio sito (`public/assets/img`): non portato nel plugin.

- `testItMakesTheVariantsAtTheRequestedWidthsWithoutEnlarging`
- `testTheDefaultWidthsAreUsedAndTheOriginalIsUntouched`
- `testTheVariantsCarryNoExifOrGps`
- `testItRefusesUnusableInputWithAMessage`

### `tests/Integration/PersonalDataTest.php` (1 di 10)

- `testCommandLineToolIsSafeByDefault`: riga di comando `bin/privacy.php`, non portata.

### `tests/Integration/ProductionCheckTest.php` (13 di 13)

Motivo: `ProductionCheck` e `bin/check-production.php` non sono nel plugin (controllano `public/`, `.env` e la tabella `admin`); in WordPress andranno in Salute del sito.

- `testAFullyReadyInstallationHasNoErrorsAndNoWarnings`
- `testNoSecretValueIsEverPrinted`
- `testEachBlockingProblemIsReportedAsAnError`
- `testPhpVersionAndExtensionsAreChecked`
- `testMissingFilesAndFoldersAreErrors`
- `testDatabaseProblemsAreErrorsWithoutLeakingTheServerMessage`
- `testAdminAccountAndApartmentsAreRequired`
- `testEachAdvisoryProblemIsAWarningNotAnError`
- `testContentWarnings`
- `testDevelopmentLeftoversAndPhpunitInVendorAreWarnings`
- `testEnvFileReadableByEveryoneIsAWarning`
- `testCountsAddUp`
- `testTheCommandReportsAndSetsTheExitCode`

### `tests/Integration/ReauthGuardTest.php` (11 di 11)

Motivo: sessione e autenticazione del vecchio admin (`ReauthGuard`, `AdminAuth`): fase 2.

- `testNothingIsConfirmedAtTheStart`
- `testTheRightPasswordConfirmsForFiveMinutesAndNotLonger`
- `testAWrongPasswordConfirmsNothingAndIsCounted`
- `testAWrongPasswordEndsAConfirmationThatWasStillValid`
- `testAfterFiveWrongPasswordsEvenTheRightOneIsRefused`
- `testASuccessForgetsThePreviousMistakes`
- `testTheConfirmationIsLostWhenItIsClearedOrTheAdminIsNotInTheSession`
- `testAClockThatWentBackwardsNeverMakesAConfirmationFresh`
- `testNoAdminInTheSessionMeansNoPasswordCheckAtAll`
- `testAnEmptyOrHugePasswordIsRefusedWithoutCostingAHash`
- `testOnlyPlainAdminPathsAreAcceptedAsAReturnAddress`

### `tests/Unit/AdminStyleTest.php` (8 di 8)

Motivo: foglio di stile e template dell'admin del vecchio sito: fase 2.

- `testEveryPairMeetsWcagAa`
- `testNoColourIsWrittenOutsideTheVariables`
- `testItReachesNothingOutsideTheSite`
- `testItStaysInsideTheBudget`
- `testTouchTargetsFocusAndMotion`
- `testTheComponentExists`
- `testTheOldAdminRulesAreNotLeftInThePublicStylesheet`
- `testNoAdminTemplateHasAScriptOrAnExternalAddress`

### `tests/Unit/ArchitectureGuardTest.php` (6 di 10)

- `testEveryOutputInATemplateIsEscapedOrOnTheReviewedList`: template del vecchio sito (fase 2 e 4).
- `testTheOutputGuardianCatchesAnUnescapedValue`: guardiano dei template (fase 2 e 4).
- `testTheTernaryRuleAcceptsFixedValuesAndRefusesAnythingElse`: guardiano dei template (fase 2 e 4).
- `testOnlyTheLayoutsMayPrintRawContent`: guardiano dei template (fase 2 e 4).
- `testTemplatesAndPublicFilesLoadNothingFromOtherSites`: template e `public/`; sostituito da `testTheTextsOfTheSiteLoadNothingFromOtherSites`.
- `testNoNodeOrFrontendBuildIsNeededToRunOrBuildTheSite`: sostituito da `testNoNodeComposerOrFrontendBuildIsNeededByThePlugin`.

### `tests/Unit/CanonicalHostTest.php` (7 di 7)

Motivo: strato HTTP (`App\Http\CanonicalHost`): fase 4.

- `testAnotherHostIsSentToTheHostOfAppUrlKeepingPathAndQuery`
- `testTheCanonicalHostIsLeftAlone`
- `testNothingHappensWithoutAnAppUrlOrAHost`
- `testOnlyGetAndHeadAreRedirected`
- `testNothingHappensBehindAProxyThatRewritesTheHost`
- `testAPortOrSubdirectoryInAppUrlIsHonoured`
- `testTheTargetNeverComesFromTheHostHeaderOrAHostileUri`

### `tests/Unit/ContrastTest.php` (3 di 3)

Motivo: foglio di stile pubblico del vecchio sito: torna con il tema (fase 4).

- `testRatioFunctionMatchesKnownValues`
- `testPaletteMeetsWcagAa`
- `testNoHardcodedLightTextOnTheLightPublicBackgrounds`

### `tests/Unit/HardeningUnitTest.php` (5 di 16)

- `testInvisibleAndDirectionControlCharactersAreRemoved`: `App\Http\InvisibleChars` (pulizia dell'input HTTP), non portata: **da portare con i moduli (fasi 2 e 5)**.
- `testVisibleTextAccentsEmojiAndNewlinesAreKept`: come sopra (`InvisibleChars`).
- `testTextThatIsNotValidUtf8IsLeftAsItIs`: come sopra (`InvisibleChars`).
- `testRequestInputIsCleanedButPasswordsAreNot`: `App\Http\Request`, strato HTTP.
- `testTheClientAddressIsAlwaysTheConnectionAddress`: `App\Http\Request`, strato HTTP: **la regola va riportata con il limite di richieste (fase 5)**.

### `tests/Unit/PublicSiteUnitTest.php` (2 di 21)

- `testEveryTextKeyUsedInTheCodeExists`: scansiona template e controller: torna con il tema (fase 4).
- `testEveryRouteKeyUsedInTemplatesExists`: scansiona i template: fase 4.

### `tests/Unit/RouterGuardTest.php` (8 di 8)

Motivo: router e guardie HTTP: sostituiti da WordPress (`admin-post`, riscritture).

- `testGuardsRunBeforeEveryAdminHandlerInOrder`
- `testAGuardThatRefusesStopsTheHandler`
- `testGuardsAlsoCoverUnknownUrlsAndWrongMethods`
- `testAnExemptRouteSkipsOnlyThatGuard`
- `testTheExemptionIsPerMethod`
- `testPathsThatOnlyLookLikeTheAdminPrefixAreNotGuarded`
- `testHeadIsTreatedAsGetAndOtherMethodsGetAllowHeader`
- `testRoutesAreListedForAudits`

### `tests/Unit/ScopeTest.php` (6 di 9)

- `testTheScanSeesTheWholeSite`: cartelle del vecchio sito; il controllo di ampiezza è dentro `testNoPaymentProvider…`.
- `testDependenciesAreOnlyMailAndTestingLibraries`: `composer.json` della radice, già coperto dal test della radice; il plugin non ha Composer (`testNoNodeComposer…`).
- `testThePublicSiteAsksOnlyForTheDataOfTheRequestFormAndNoPassword`: template pubblici: fase 5.
- `testTheOnlyLoginIsTheAdminLoginAndThereIsNoSignUp`: router: l'accesso è di WordPress (fase 2).
- `testOnlyTheAdminControllersCanDecideAboutRequestsAndStays`: controller: **da riscrivere sulle pagine admin (fase 2)**.
- `testThePublicFlowOnlyEverCreatesPendingRequests`: controller del modulo (fase 5); la parte sullo schema è in `testANewRequestIsPendingByDefaultInTheSchema`.
