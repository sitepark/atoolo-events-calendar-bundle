<?php

declare(strict_types=1);

namespace Atoolo\EventsCalendar\Test\Service\GraphQL\Query;

use Atoolo\EventsCalendar\Service\GraphQL\Query\SearchEvents;
use Atoolo\GraphQL\Search\Input\InputFilter;
use Atoolo\GraphQL\Search\Input\SearchContextInput;
use Atoolo\GraphQL\Search\Input\SearchInput;
use Atoolo\GraphQL\Search\Query\Context\ContextDispatcher;
use Atoolo\GraphQL\Search\Query\Search as GraphQLSearch;
use Atoolo\GraphQL\Search\Service\SolrInputGuard;
use Atoolo\Search\Dto\Search\Query\SearchQuery;
use Atoolo\Search\Dto\Search\Result\SearchResult;
use Atoolo\Search\Search;
use Exception;
use InvalidArgumentException;
use Overblog\GraphQLBundle\Error\UserError;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(SearchEvents::class)]
class SearchEventsTest extends TestCase
{
    private SearchEvents $searchEvents;
    private Search $search;
    private ContextDispatcher $contextDispatcher;

    public function setUp(): void
    {
        $this->search = $this->createMock(Search::class);

        $this->contextDispatcher = $this->createMock(ContextDispatcher::class);
        $this->searchEvents = new SearchEvents(
            $this->search,
            $this->contextDispatcher,
        );
    }

    public function testSearchEventsWithoutContext(): void
    {
        $searchInput = new SearchInput();
        $searchInput->context = null;

        $expectedResult = new SearchResult(0, 10, 0, [], [], null, 0);

        $this->contextDispatcher
            ->expects($this->never())
            ->method('dispatch');
        $this->search
            ->expects($this->once())
            ->method('search')
            ->with($this->isInstanceOf(SearchQuery::class))
            ->willReturn($expectedResult);
        $result = $this->searchEvents->searchEvents($searchInput);

        $this->assertSame($expectedResult, $result);
    }

    public function testSearchEventsWithMaxLimit(): void
    {
        $searchInput = new SearchInput();
        $searchInput->limit = 50;

        $this->search
            ->expects($this->once())
            ->method('search')
            ->with($this->callback(fn(SearchQuery $query) => $query->limit === 20))
            ->willReturn(new SearchResult(0, 20, 0, [], [], null, 0));

        $searchEvents = new SearchEvents(
            $this->search,
            $this->contextDispatcher,
            maxLimit: 20,
        );
        $searchEvents->searchEvents($searchInput);
    }

    public function testSearchEventsWithContext(): void
    {
        $searchInput = new SearchInput();
        $context = new SearchContextInput();
        $searchInput->context = $context;

        $expectedResult = new SearchResult(0, 10, 0, [], [], null, 0);

        $this->contextDispatcher
            ->expects($this->once())
            ->method('dispatch')
            ->with($context);
        $this->search
            ->expects($this->once())
            ->method('search')
            ->with($this->isInstanceOf(SearchQuery::class))
            ->willReturn($expectedResult);

        $result = $this->searchEvents->searchEvents($searchInput);
        $this->assertSame($expectedResult, $result);
    }

    public function testSearchEventsThrowsUserErrorOnException(): void
    {
        $searchInput = new SearchInput();

        $originalException = new Exception('Solr HTTP error: internal details');
        $this->search
            ->expects($this->once())
            ->method('search')
            ->with($this->isInstanceOf(SearchQuery::class))
            ->willThrowException($originalException);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('error')
            ->with($this->stringContains('Solr HTTP error: internal details'));

        $searchEvents = new SearchEvents(
            $this->search,
            $this->contextDispatcher,
            $logger,
        );

        $this->expectException(UserError::class);
        $this->expectExceptionMessage(GraphQLSearch::ERROR_MESSAGE);

        $searchEvents->searchEvents($searchInput);
    }

    public function testSearchEventsWithUnsafeInput(): void
    {
        $filter = new InputFilter();
        $filter->query = '{!lucene}a';
        $searchInput = new SearchInput();
        $searchInput->filter = [$filter];

        $this->search
            ->expects($this->never())
            ->method('search');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(SolrInputGuard::ERROR_MESSAGE);

        $this->searchEvents->searchEvents($searchInput);
    }
}
