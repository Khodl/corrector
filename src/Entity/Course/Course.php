<?php

namespace App\Entity\Course;

use App\Entity\School\SchoolClass;
use App\Entity\Trait\TimestampableTrait;
use App\Entity\Trait\UuidTrait;
use App\Repository\Course\CourseRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CourseRepository::class)]
class Course
{
    use UuidTrait;
    use TimestampableTrait;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    /**
     * @var Collection<int, Lesson>
     */
    #[ORM\OneToMany(targetEntity: Lesson::class, mappedBy: 'course', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    private Collection $lessons;

    /**
     * @var Collection<int, SchoolClass>
     */
    #[ORM\ManyToMany(targetEntity: SchoolClass::class, mappedBy: 'courses')]
    #[ORM\OrderBy(['name' => 'ASC'])]
    private Collection $schoolClasses;

    public function __construct()
    {
        $this->lessons = new ArrayCollection();
        $this->schoolClasses = new ArrayCollection();
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * @return Collection<int, Lesson>
     */
    public function getLessons(): Collection
    {
        return $this->lessons;
    }

    /**
     * Adds the lesson; when it has no position yet, it goes after the last one.
     */
    public function addLesson(Lesson $lesson): static
    {
        if (!$this->lessons->contains($lesson)) {
            if (null === $lesson->getPosition()) {
                $lesson->setPosition($this->getNextLessonPosition());
            }
            $this->lessons->add($lesson);
            $lesson->setCourse($this);
        }

        return $this;
    }

    public function removeLesson(Lesson $lesson): static
    {
        $this->lessons->removeElement($lesson);

        return $this;
    }

    public function getNextLessonPosition(): int
    {
        $max = 0;
        foreach ($this->lessons as $lesson) {
            $max = max($max, (int) $lesson->getPosition());
        }

        return $max + 1;
    }

    /**
     * @return Collection<int, SchoolClass>
     */
    public function getSchoolClasses(): Collection
    {
        return $this->schoolClasses;
    }

    public function addSchoolClass(SchoolClass $schoolClass): static
    {
        if (!$this->schoolClasses->contains($schoolClass)) {
            $this->schoolClasses->add($schoolClass);
            $schoolClass->addCourse($this);
        }

        return $this;
    }

    public function removeSchoolClass(SchoolClass $schoolClass): static
    {
        if ($this->schoolClasses->removeElement($schoolClass)) {
            $schoolClass->removeCourse($this);
        }

        return $this;
    }

    public function __toString(): string
    {
        return (string) $this->title;
    }
}
